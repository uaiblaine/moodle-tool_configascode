<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace tool_configascode\local;

/**
 * Replaces the files a Text block's text references by plain-text markers naming them, and finds those markers again.
 *
 * Core stores a reference to a file of the block's own area as @@PLUGINFILE@@/<path> (file_save_draft_area_files()).
 * The file stays on this site, so the export keeps the text and puts in each reference's place a marker the next site's
 * administrator reads on the Dashboard: '[Image to upload: banner.png]' for an image element, '[File to upload: x]' for
 * anything else ({@see self::replace()}). The text is changed with regular expressions over the tags rather than
 * re-serialised through DOMDocument, which would rewrite every other part of the administrator's HTML (entities,
 * self-closing tags, attribute quotes): an img element becomes the marker; a link to a file becomes its own text
 * followed by the marker; any other attribute naming a file is removed, the marker following the tag; and any reference
 * left anywhere else (text, a malformed tag, an unquoted URL) is replaced by its marker in place. The last pass makes the
 * promise hold whatever the HTML looks like: no @@PLUGINFILE@@ is left.
 *
 * A marker's name is the base name of the URL-decoded path, without control, format or bracket characters, escaped for
 * HTML: the text is HTML and the name comes from a file somebody uploaded. A marker found again carries no control or
 * format character either, whatever entity the text spelled one with: the command line and the task log print it.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class dashboard_markers {
    /** An image element's file: shown where the image was. */
    public const KIND_IMAGE = 'image';

    /** Any other file: a link, a background, a media source. */
    public const KIND_FILE = 'file';

    /** The longest file name a marker carries, in characters. */
    private const MAX_NAME = 100;

    /** One attribute of a tag: name, and a quoted or unquoted value. */
    private const ATTRIBUTE = '\s+[^\s"\'>\/=]+(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'=<>\x60]+))?';

    /** Control and format characters (C0, C1, bidirectional marks and overrides), which no printed name keeps. */
    private const CONTROL = '/[\p{Cc}\p{Cf}]+/u';

    /** A file reference: the placeholder and its path, up to a quote, space, bracket or the tag's end. */
    private const REFERENCE = '@@PLUGINFILE@@[^\s"\'<>()]*';

    /**
     * Replaces every file reference of a text by its marker.
     *
     * @param string $text The text as the block stores it.
     * @return array An array with 'text' (holding no @@PLUGINFILE@@) and 'markers' (in the order they were written, each
     *     with 'kind' (a KIND_ constant), 'name' (plain text) and 'text' (the marker, plain text)).
     */
    public static function replace(string $text): array {
        $markers = [];
        $tag = '(?:' . self::ATTRIBUTE . ')*\s*\/?>';

        // An image element: the marker takes its place.
        $text = preg_replace_callback(
            '/<img\b' . $tag . '/i',
            function (array $match) use (&$markers): string {
                if (!str_contains($match[0], dashboard_file::PLUGINFILE)) {
                    return $match[0];
                }
                return self::marker(self::KIND_IMAGE, self::first_reference($match[0]), $markers);
            },
            $text
        ) ?? self::fallback($text, $markers);

        // A link to a file: its own text stays, the marker follows it.
        $text = preg_replace_callback(
            '/<a\b(' . $tag . ')(.*?)<\/a\s*>/is',
            function (array $match) use (&$markers): string {
                if (!str_contains($match[1], dashboard_file::PLUGINFILE)) {
                    return $match[0];
                }
                return $match[2] . ' ' . self::marker(self::KIND_FILE, self::first_reference($match[1]), $markers);
            },
            $text
        ) ?? self::fallback($text, $markers);

        // Any other tag: the attributes naming a file go, the marker follows the tag.
        $text = preg_replace_callback(
            '/<[a-z][a-z0-9]*\b' . $tag . '/i',
            function (array $match) use (&$markers): string {
                if (!str_contains($match[0], dashboard_file::PLUGINFILE)) {
                    return $match[0];
                }
                $references = [];
                $clean = preg_replace_callback(
                    '/' . self::ATTRIBUTE . '/',
                    function (array $attribute) use (&$references): string {
                        if (!str_contains($attribute[0], dashboard_file::PLUGINFILE)) {
                            return $attribute[0];
                        }
                        preg_match_all('/' . self::REFERENCE . '/', $attribute[0], $found);
                        array_push($references, ...$found[0]);
                        return '';
                    },
                    $match[0]
                );
                if ($clean === null || str_contains($clean, dashboard_file::PLUGINFILE)) {
                    // Left to the last pass, which replaces each reference where it stands.
                    return $match[0];
                }
                $after = '';
                foreach ($references as $reference) {
                    $after .= ' ' . self::marker(self::KIND_FILE, $reference, $markers);
                }
                return $clean . $after;
            },
            $text
        ) ?? self::fallback($text, $markers);

        return ['text' => self::fallback($text, $markers), 'markers' => $markers];
    }

    /**
     * The last pass: every reference left becomes its marker where it stands, and a bare placeholder goes.
     *
     * @param string $text The text.
     * @param array $markers The markers so far; added to.
     * @return string A text without @@PLUGINFILE@@.
     */
    private static function fallback(string $text, array &$markers): string {
        $text = preg_replace_callback(
            '/' . self::REFERENCE . '/',
            function (array $match) use (&$markers): string {
                return self::marker(self::KIND_FILE, $match[0], $markers);
            },
            $text
        ) ?? '';
        return str_replace(dashboard_file::PLUGINFILE, '', $text);
    }

    /**
     * The first file reference in a piece of text.
     *
     * @param string $text A tag.
     * @return string
     */
    private static function first_reference(string $text): string {
        preg_match('/' . self::REFERENCE . '/', $text, $match);
        return $match[0] ?? dashboard_file::PLUGINFILE;
    }

    /**
     * Writes a marker for a reference and records it.
     *
     * @param string $kind A KIND_ constant.
     * @param string $reference The reference, '@@PLUGINFILE@@/path?query'.
     * @param array $markers The markers so far; added to.
     * @return string The marker, escaped for HTML.
     */
    private static function marker(string $kind, string $reference, array &$markers): string {
        $name = self::name($reference);
        $text = ($kind === self::KIND_IMAGE)
            ? get_string('dashboard_markerimage', 'tool_configascode', $name)
            : get_string('dashboard_markerfile', 'tool_configascode', $name);
        $markers[] = ['kind' => $kind, 'name' => $name, 'text' => $text];
        return s($text);
    }

    /**
     * The file name a reference names, as plain text a marker can hold.
     *
     * @param string $reference The reference.
     * @return string
     */
    private static function name(string $reference): string {
        $path = substr($reference, strlen(dashboard_file::PLUGINFILE));
        $path = preg_split('/[?#]/', $path)[0];
        // Decoded first, so an encoded slash or backslash cannot carry a directory into the name.
        $path = str_replace('\\', '/', rawurldecode($path));
        $name = mb_convert_encoding(basename($path), 'UTF-8', 'UTF-8');
        $name = preg_replace('/[\p{Cc}\p{Cf}\[\]]+/u', '', $name) ?? '';
        $name = trim(\core_text::substr($name, 0, self::MAX_NAME));
        return ($name === '') ? get_string('dashboard_markerunnamed', 'tool_configascode') : $name;
    }

    /**
     * The markers a text holds, as {@see self::replace()} writes them in this language or in English.
     *
     * The file may come from a site of another language; the doors list these so the administrator knows what to upload.
     *
     * @param string $text A Text block's text.
     * @return string[] The markers, plain text, in their order in the text.
     */
    public static function find(string $text): array {
        // A byte that is no UTF-8 makes the /u pattern fail, and the text would show no marker.
        $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        $patterns = [];
        $manager = get_string_manager();
        foreach (array_unique([current_language(), 'en']) as $language) {
            foreach (['dashboard_markerimage', 'dashboard_markerfile'] as $identifier) {
                $shape = $manager->get_string($identifier, 'tool_configascode', '@@NAME@@', $language);
                $patterns[] = str_replace(preg_quote('@@NAME@@', '/'), '[^\[\]<>\n]{1,200}?', preg_quote(s($shape), '/'));
            }
        }
        preg_match_all('/' . implode('|', array_unique($patterns)) . '/u', $text, $found, PREG_OFFSET_CAPTURE);
        return array_map(
            fn(array $match): string => preg_replace(
                self::CONTROL,
                '',
                html_entity_decode($match[0], ENT_QUOTES | ENT_HTML5, 'UTF-8')
            ) ?? '',
            $found[0]
        );
    }
}
