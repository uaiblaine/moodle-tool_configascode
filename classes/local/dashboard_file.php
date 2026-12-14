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

use moodle_exception;
use tool_configascode\helper;

/**
 * Reads and writes policy/<environment>.dashboard.php, the initial Dashboard and My courses page of an environment.
 *
 * The file is read as text, tokenised by {@see policy_reader::statements()}, never included. It holds the guard and
 * statements of exactly two shapes:
 *
 * - `$dashboard['<page>']['<region>'] = [ entry, ... ];`, the blocks of one region of a page in their order on it;
 * - `$dashboard['<page>'] = [];`, a page with no blocks.
 *
 * A page is '__default' or '__courses' ({@see self::PAGES}); a region a stored region name ({@see self::REGION}); an
 * entry `['block' => '<name>', 'visible' => bool, 'config' => [...]]`, 'visible' and 'config' optional. A config holds
 * string keys ({@see self::CONFIG_KEY}) whose values are literals of {@see policy_reader::literal()}, one of the
 * FORMAT_ constants of {@see self::FORMATS}, or arrays of those at most {@see self::CONFIG_DEPTH} levels deep. Anything
 * else, a page or region assigned twice, a key written twice in one array, or a string holding @@PLUGINFILE@@ (a file of
 * another site's block, which this file cannot carry), makes the whole file unreadable: one line no apply can follow
 * leaves every page out, since a page applied without it might not be the page the file describes.
 *
 * {@see self::render()} writes exactly this grammar and reads its own text back before returning it, so a generated
 * file is never one the reader refuses.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dashboard_file {
    /** The end of the file's name, after the environment. */
    public const SUFFIX = '.dashboard.php';

    /** The default Dashboard: the my_pages row without a user, private. */
    public const PAGE_DEFAULT = '__default';

    /** The default My courses page: the my_pages row without a user, public. */
    public const PAGE_COURSES = '__courses';

    /** The pages a file may hold, with the 'private' flag of their my_pages row. */
    public const PAGES = [self::PAGE_DEFAULT => 1, self::PAGE_COURSES => 0];

    /** A region as core stores it in block_instances.defaultregion and block_positions.region. */
    public const REGION = '/^[a-z][a-z0-9-]{0,31}$/D';

    /** A block's name, without its 'block_' prefix. */
    public const BLOCK = '/^[a-z][a-z0-9_]*$/D';

    /** A key of a block's settings, or of an array inside them. */
    public const CONFIG_KEY = '/^[A-Za-z0-9_]{1,100}$/D';

    /** How deep arrays may nest inside a setting's value. */
    public const CONFIG_DEPTH = 2;

    /** The text formats a setting may name by their constant, with the value each holds. */
    public const FORMATS = [
        'FORMAT_MOODLE' => FORMAT_MOODLE,
        'FORMAT_HTML' => FORMAT_HTML,
        'FORMAT_PLAIN' => FORMAT_PLAIN,
        'FORMAT_MARKDOWN' => FORMAT_MARKDOWN,
    ];

    /** The settings the Text block's edit form stores, the only ones a file may give it. */
    public const HTML_KEYS = ['title', 'text', 'format', 'classes'];

    /**
     * CSS class names separated by spaces, as the Text block prints its 'classes' into a class attribute when
     * $CFG->block_html_allowcssclasses is on: its form stores PARAM_TEXT, which keeps quotes and angle brackets. A space
     * must part two names, so a text has one way to match and a long refused one cannot backtrack past the limit.
     */
    public const HTML_CLASSES = '/^ *(?:-?[A-Za-z_][A-Za-z0-9_-]*(?: +-?[A-Za-z_][A-Za-z0-9_-]*)*)? *$/D';

    /** The placeholder core stores for a file of the block's own area: such a text cannot travel. */
    public const PLUGINFILE = '@@PLUGINFILE@@';

    /** The whole file could not be read: too large, a link out of the directory, or not readable. */
    public const UNREAD_FILE = 'file';

    /** A statement of no shape the file has. */
    public const UNREAD_STATEMENT = 'statement';

    /** A page other than the two. */
    public const UNREAD_PAGE = 'page';

    /** A region name core would not store. */
    public const UNREAD_REGION = 'region';

    /** A page or region assigned twice, or a key written twice in one array. */
    public const UNREAD_DUPLICATE = 'duplicate';

    /** An entry that is not a block with its optional visibility and settings. */
    public const UNREAD_ENTRY = 'entry';

    /** A block name that is not one. */
    public const UNREAD_BLOCK = 'block';

    /** Settings outside the grammar. */
    public const UNREAD_CONFIG = 'config';

    /** A string holding @@PLUGINFILE@@. */
    public const UNREAD_PLUGINFILE = 'pluginfile';

    /** The keys an entry may have. */
    private const ENTRY_KEYS = ['block', 'visible', 'config'];

    /** The guards a file may start with, as tokens joined by one space: those {@see policy_reader} accepts. */
    private const GUARDS = [
        "defined ( 'TOOL_CONFIGASCODE_APPLYPOLICY_INCLUDED' ) || defined ( 'MOODLE_INTERNAL' ) || die ( ) ;",
        "defined ( 'MOODLE_INTERNAL' ) || die ( ) ;",
        "defined ( 'MOODLE_INTERNAL' ) || die ;",
    ];

    /** The variable the file assigns. */
    private const VARIABLE = '$dashboard';

    /** Arrays nest at most this deep in one statement: region list, entry, config, then CONFIG_DEPTH levels. */
    private const MAX_NESTING = 3 + self::CONFIG_DEPTH;

    /** A decimal integer as {@see policy_reader::literal()} reads one. */
    private const INTEGER = '/^-?(0|[1-9][0-9]{0,17})$/D';

    /** A decimal float as {@see policy_reader::literal()} reads one. */
    private const FLOAT = '/^-?[0-9]{1,18}\.[0-9]{1,18}$/D';

    /** @var ?array Where the text being parsed stopped being readable: 'line' and 'reason'. */
    private ?array $error = null;

    /**
     * The file's base name for an environment.
     *
     * @param string $environment A normalised environment name.
     * @return string
     */
    public static function filename(string $environment): string {
        return $environment . self::SUFFIX;
    }

    /**
     * Reads the file of an environment.
     *
     * @param string $environment The environment name, validated as {@see policy_reader::read()} validates it.
     * @return array An array with 'environment' (the normalised name), 'file' (base name), 'exists' (bool), 'error'
     *     (?array with 'line', 0 for the whole file, and 'reason', an UNREAD_ constant: then 'pages' is empty) and 'pages'
     *     (by page, in the file's order: by region, in the file's order, the list of its entries, each with 'block',
     *     'visible' (bool) and 'config' (array, [] without settings); a page written as [] has no regions).
     * @throws moodle_exception When the environment name is not one a policy can have.
     */
    public function read(string $environment): array {
        if (!policy_export::is_valid_environment($environment)) {
            throw new moodle_exception('export_invalidenvironment', 'tool_configascode');
        }
        $environment = helper::normalise_environment($environment);
        if (preg_match('/^[a-z0-9_\-]+$/D', $environment) !== 1) {
            throw new moodle_exception('export_invalidenvironment', 'tool_configascode');
        }
        $filename = self::filename($environment);
        $result = ['environment' => $environment, 'file' => $filename, 'exists' => false, 'error' => null, 'pages' => []];

        $directory = realpath($this->policy_directory());
        $path = $this->policy_directory() . '/' . $filename;
        if ($directory === false || !is_file($path)) {
            return $result;
        }
        $result['exists'] = true;

        // A link out of the directory, or a file too large to tokenise, is not read at all.
        $real = realpath($path);
        $size = ($real === false) ? false : filesize($real);
        $text = ($real === false || dirname($real) !== $directory || $size === false || $size > policy_reader::MAX_FILE_SIZE)
            ? false : file_get_contents($real);
        if ($text === false) {
            $result['error'] = ['line' => 0, 'reason' => self::UNREAD_FILE];
            return $result;
        }
        $parsed = $this->parse($text);
        $result['error'] = $parsed['error'];
        $result['pages'] = $parsed['pages'];
        return $result;
    }

    /**
     * Reads the text of a file.
     *
     * @param string $text PHP text.
     * @return array An array with 'error' and 'pages', as {@see self::read()}.
     */
    public function parse(string $text): array {
        $this->error = null;
        $pages = [];
        $assigned = [];
        foreach (policy_reader::statements($text) as $statement) {
            if (in_array(implode(' ', array_column($statement, 1)), self::GUARDS, true)) {
                continue;
            }
            if (!$this->read_statement($statement, $pages, $assigned)) {
                return ['error' => $this->error, 'pages' => []];
            }
        }
        return ['error' => null, 'pages' => $pages];
    }

    /**
     * The directory holding the policies: the plugin's policy/ directory; a seam for tests.
     *
     * @return string
     */
    protected function policy_directory(): string {
        return dirname(__DIR__, 2) . '/policy';
    }

    /**
     * Reads one statement into the pages.
     *
     * @param array $statement Tokens of the statement.
     * @param array $pages The pages read so far.
     * @param array $assigned What was assigned so far: 'page' and 'page/region' keys.
     * @return bool False when the file stops being readable here, with the reason in {@see self::$error}.
     */
    private function read_statement(array $statement, array &$pages, array &$assigned): bool {
        $line = $statement[0][2];
        $texts = array_column($statement, 1);
        if ($statement[0][0] !== T_VARIABLE || $texts[0] !== self::VARIABLE || count($statement) < 7) {
            return $this->fail($line, self::UNREAD_STATEMENT);
        }
        $page = (($texts[1] ?? null) === '[' && ($texts[3] ?? null) === ']')
            ? policy_reader::string_literal($statement[2]) : null;
        if ($page === null) {
            return $this->fail($line, self::UNREAD_STATEMENT);
        }
        if (!array_key_exists($page, self::PAGES)) {
            return $this->fail($line, self::UNREAD_PAGE);
        }

        // The whole page, written empty: `$dashboard['page'] = [];`.
        if ($texts[4] === '=') {
            if (array_slice($texts, 5) !== ['[', ']', ';']) {
                return $this->fail($line, self::UNREAD_STATEMENT);
            }
            if (isset($assigned[$page]) || isset($pages[$page])) {
                return $this->fail($line, self::UNREAD_DUPLICATE);
            }
            $assigned[$page] = true;
            $pages[$page] = [];
            return true;
        }

        // One region: the page's key, the region's key, then the list of its blocks.
        $region = ($texts[4] === '[' && ($texts[6] ?? null) === ']' && ($texts[7] ?? null) === '=')
            ? policy_reader::string_literal($statement[5]) : null;
        if ($region === null || end($texts) !== ';') {
            return $this->fail($line, self::UNREAD_STATEMENT);
        }
        if (preg_match(self::REGION, $region) !== 1) {
            return $this->fail($line, self::UNREAD_REGION);
        }
        if (isset($assigned[$page]) || isset($assigned[$page . '/' . $region])) {
            return $this->fail($line, self::UNREAD_DUPLICATE);
        }
        $assigned[$page . '/' . $region] = true;

        $tokens = array_slice($statement, 8, -1);
        if ($tokens === []) {
            return $this->fail($line, self::UNREAD_STATEMENT);
        }
        $position = 0;
        $value = $this->parse_value($tokens, $position, 0);
        if ($value === null) {
            return false;
        }
        if ($position !== count($tokens)) {
            return $this->fail($tokens[$position][2] ?? $line, self::UNREAD_STATEMENT);
        }
        $reason = self::region_error($value[0]);
        if ($reason !== null) {
            return $this->fail($line, $reason);
        }
        $pages[$page] ??= [];
        // An empty region adds nothing to the page, which is still in the file.
        if ($value[0] !== []) {
            $pages[$page][$region] = self::normalise_entries($value[0]);
        }
        return true;
    }

    /**
     * Records why the text stopped being readable, keeping the first reason.
     *
     * @param int $line The line.
     * @param string $reason An UNREAD_ constant.
     * @return bool False.
     */
    private function fail(int $line, string $reason): bool {
        $this->error ??= ['line' => $line, 'reason' => $reason];
        return false;
    }

    /**
     * Parses one value of the grammar: a literal, a FORMAT_ constant, or a short array of values.
     *
     * @param array $tokens The tokens of the expression.
     * @param int $position Where the value starts; moved past it.
     * @param int $depth How many arrays enclose it.
     * @return ?array The value in a one-element array (a null literal told from no value), or null with the reason set.
     */
    private function parse_value(array $tokens, int &$position, int $depth): ?array {
        $token = $tokens[$position] ?? null;
        if ($token === null) {
            $this->fail($tokens[count($tokens) - 1][2], self::UNREAD_STATEMENT);
            return null;
        }
        if ($token[0] === '[') {
            return ($depth >= self::MAX_NESTING) ? $this->fail_value($token[2], self::UNREAD_CONFIG)
                : $this->parse_array($tokens, $position, $depth + 1);
        }
        if ($token[0] === T_STRING && array_key_exists($token[1], self::FORMATS)) {
            $position++;
            return [self::FORMATS[$token[1]]];
        }
        $length = ($token[1] === '-') ? 2 : 1;
        $literal = policy_reader::literal(array_slice($tokens, $position, $length));
        if ($literal === null) {
            return $this->fail_value($token[2], self::UNREAD_STATEMENT);
        }
        if (is_string($literal[0]) && str_contains($literal[0], self::PLUGINFILE)) {
            return $this->fail_value($token[2], self::UNREAD_PLUGINFILE);
        }
        $position += $length;
        return $literal;
    }

    /**
     * Records a reason and answers no value.
     *
     * @param int $line The line.
     * @param string $reason An UNREAD_ constant.
     * @return null
     */
    private function fail_value(int $line, string $reason): null {
        $this->fail($line, $reason);
        return null;
    }

    /**
     * Parses a short array: `[]`, `[v, v]` or `[k => v, k => v]`, a trailing comma allowed, keys never mixed with none.
     *
     * @param array $tokens The tokens of the expression.
     * @param int $position Where '[' stands; moved past the matching ']'.
     * @param int $depth How many arrays enclose its items, itself included.
     * @return ?array The array in a one-element array, or null with the reason set.
     */
    private function parse_array(array $tokens, int &$position, int $depth): ?array {
        $line = $tokens[$position][2];
        $position++;
        $array = [];
        $keyed = null;
        while (($tokens[$position][0] ?? null) !== ']') {
            if (!isset($tokens[$position])) {
                return $this->fail_value($line, self::UNREAD_STATEMENT);
            }
            $haskey = ($tokens[$position + 1][0] ?? null) === T_DOUBLE_ARROW
                || ($tokens[$position][1] === '-' && ($tokens[$position + 2][0] ?? null) === T_DOUBLE_ARROW);
            if ($keyed !== null && $keyed !== $haskey) {
                return $this->fail_value($tokens[$position][2], self::UNREAD_STATEMENT);
            }
            $keyed = $haskey;
            $key = null;
            if ($haskey) {
                $keyline = $tokens[$position][2];
                $key = $this->parse_value($tokens, $position, self::MAX_NESTING);
                if ($key === null) {
                    return null;
                }
                if (!is_int($key[0]) && !is_string($key[0])) {
                    return $this->fail_value($keyline, self::UNREAD_STATEMENT);
                }
                if (array_key_exists($key[0], $array) || (is_string($key[0]) && is_numeric($key[0]))) {
                    // PHP casts a numeric string key to an int, so it could meet another key unseen.
                    $reason = (is_string($key[0]) && is_numeric($key[0])) ? self::UNREAD_CONFIG : self::UNREAD_DUPLICATE;
                    return $this->fail_value($keyline, $reason);
                }
                $position++;
            }
            $value = $this->parse_value($tokens, $position, $depth);
            if ($value === null) {
                return null;
            }
            if ($key === null) {
                $array[] = $value[0];
            } else {
                $array[$key[0]] = $value[0];
            }
            $next = $tokens[$position][0] ?? null;
            if ($next === ',') {
                $position++;
            } else if ($next !== ']') {
                return $this->fail_value($tokens[$position][2] ?? $line, self::UNREAD_STATEMENT);
            }
        }
        $position++;
        return [$array];
    }

    /**
     * Why a region's value is outside the grammar.
     *
     * @param mixed $entries The region's value.
     * @return ?string An UNREAD_ constant, or null when it is a list of entries.
     */
    public static function region_error(mixed $entries): ?string {
        if (!is_array($entries) || !array_is_list($entries)) {
            return self::UNREAD_ENTRY;
        }
        foreach ($entries as $entry) {
            $reason = self::entry_error($entry);
            if ($reason !== null) {
                return $reason;
            }
        }
        return null;
    }

    /**
     * Why an entry is outside the grammar.
     *
     * @param mixed $entry One entry of a region.
     * @return ?string An UNREAD_ constant, or null.
     */
    public static function entry_error(mixed $entry): ?string {
        if (!is_array($entry) || array_diff(array_keys($entry), self::ENTRY_KEYS) !== [] || !isset($entry['block'])) {
            return self::UNREAD_ENTRY;
        }
        if (!is_string($entry['block']) || preg_match(self::BLOCK, $entry['block']) !== 1) {
            return self::UNREAD_BLOCK;
        }
        if (array_key_exists('visible', $entry) && !is_bool($entry['visible'])) {
            return self::UNREAD_ENTRY;
        }
        if (array_key_exists('config', $entry)) {
            return self::config_error($entry['config']);
        }
        return null;
    }

    /**
     * Whether a block's settings are outside the ones its own edit form stores, for the blocks whose settings the run writes
     * with no form of theirs: the Text block. The one rule of the run ({@see initial_dashboard::plan()}) and the export
     * ({@see initial_dashboard::export()}), so a block the export offers is one the run writes.
     *
     * @param string $block The block's name.
     * @param array $config Its settings, inside the grammar of {@see self::config_error()}.
     * @return bool
     */
    public static function block_config_refused(string $block, array $config): bool {
        if ($block !== 'html') {
            return false;
        }
        if (array_diff(array_keys($config), self::HTML_KEYS) !== []) {
            return true;
        }
        foreach (['title', 'text', 'classes'] as $key) {
            if (array_key_exists($key, $config) && !is_string($config[$key])) {
                return true;
            }
        }
        $format = $config['format'] ?? FORMAT_HTML;
        if (!(is_string($format) || is_int($format)) || !in_array((string)$format, self::FORMATS, true)) {
            return true;
        }
        $classes = $config['classes'] ?? '';
        return strlen($classes) > 255 || preg_match(self::HTML_CLASSES, $classes) !== 1;
    }

    /**
     * Why a block's settings are outside the grammar: the one rule of the reader, the renderer and the export.
     *
     * @param mixed $config The settings.
     * @return ?string UNREAD_CONFIG, UNREAD_PLUGINFILE, or null when the file can carry them.
     */
    public static function config_error(mixed $config): ?string {
        if (!is_array($config)) {
            return self::UNREAD_CONFIG;
        }
        foreach ($config as $key => $value) {
            if (!is_string($key) || preg_match(self::CONFIG_KEY, $key) !== 1 || is_numeric($key)) {
                return self::UNREAD_CONFIG;
            }
            $reason = self::value_error($value, 0);
            if ($reason !== null) {
                return $reason;
            }
        }
        return null;
    }

    /**
     * Why one setting's value is outside the grammar.
     *
     * @param mixed $value The value.
     * @param int $depth How many arrays of the setting enclose it.
     * @return ?string UNREAD_CONFIG, UNREAD_PLUGINFILE, or null.
     */
    private static function value_error(mixed $value, int $depth): ?string {
        if (is_array($value)) {
            if ($depth >= self::CONFIG_DEPTH) {
                return self::UNREAD_CONFIG;
            }
            foreach ($value as $key => $item) {
                if (is_string($key) && (preg_match(self::CONFIG_KEY, $key) !== 1 || is_numeric($key))) {
                    return self::UNREAD_CONFIG;
                }
                if (is_int($key) && preg_match(self::INTEGER, (string)$key) !== 1) {
                    return self::UNREAD_CONFIG;
                }
                $reason = self::value_error($item, $depth + 1);
                if ($reason !== null) {
                    return $reason;
                }
            }
            return null;
        }
        return match (true) {
            is_string($value) && !mb_check_encoding($value, 'UTF-8') => self::UNREAD_CONFIG,
            is_string($value) => str_contains($value, self::PLUGINFILE) ? self::UNREAD_PLUGINFILE : null,
            is_bool($value), $value === null => null,
            is_int($value) => (preg_match(self::INTEGER, (string)$value) === 1) ? null : self::UNREAD_CONFIG,
            is_float($value) => (is_finite($value) && preg_match(self::FLOAT, var_export($value, true)) === 1)
                ? null : self::UNREAD_CONFIG,
            default => self::UNREAD_CONFIG,
        };
    }

    /**
     * Entries with their optional keys filled: visible true, no settings.
     *
     * @param array $entries Entries of the grammar.
     * @return array
     */
    private static function normalise_entries(array $entries): array {
        return array_map(fn(array $entry): array => [
            'block' => $entry['block'],
            'visible' => $entry['visible'] ?? true,
            'config' => $entry['config'] ?? [],
        ], $entries);
    }

    /**
     * Writes the file of an environment.
     *
     * @param string $environment The normalised environment the file is for, named in its header.
     * @param array $pages By page: by region, the list of entries ('block', optional 'visible' and 'config'); a page with
     *     no regions is written as []. Empty regions are not written.
     * @return string The file's text.
     * @throws moodle_exception When the pages hold anything the reader would refuse, or the text does not read back as
     *     them: export_invalidenvironment, dashboardexport_unwritable.
     */
    public function render(string $environment, array $pages): string {
        if (preg_match('/^[a-z0-9_\-]+$/D', $environment) !== 1) {
            throw new moodle_exception('export_invalidenvironment', 'tool_configascode');
        }
        $expected = [];
        $lines = self::header($environment);
        foreach ($pages as $page => $regions) {
            if (!is_string($page) || !array_key_exists($page, self::PAGES) || !is_array($regions)) {
                throw new moodle_exception('dashboardexport_unwritable', 'tool_configascode');
            }
            $expected[$page] = [];
            $written = false;
            foreach ($regions as $region => $entries) {
                if (!is_string($region) || preg_match(self::REGION, $region) !== 1 || self::region_error($entries) !== null) {
                    throw new moodle_exception('dashboardexport_unwritable', 'tool_configascode');
                }
                if ($entries === []) {
                    continue;
                }
                $expected[$page][$region] = self::normalise_entries($entries);
                $lines[] = self::VARIABLE . '[' . self::quote($page) . '][' . self::quote($region) . '] = [';
                foreach ($entries as $entry) {
                    $lines = array_merge($lines, self::entry_lines($entry));
                }
                $lines[] = '];';
                $written = true;
            }
            if (!$written) {
                $lines[] = self::VARIABLE . '[' . self::quote($page) . '] = [];';
            }
        }
        $lines[] = '';
        $lines[] = '// phpcs:enable';
        $text = implode("\n", $lines) . "\n";

        // The reader is the judge of what the renderer wrote: a text that does not read back as the pages is not given out.
        $read = $this->parse($text);
        if ($read['error'] !== null || $read['pages'] !== $expected) {
            throw new moodle_exception('dashboardexport_unwritable', 'tool_configascode');
        }
        return $text;
    }

    /**
     * The lines of one entry.
     *
     * @param array $entry An entry of the grammar.
     * @return string[]
     */
    private static function entry_lines(array $entry): array {
        $head = '    [\'block\' => ' . self::quote($entry['block']);
        if (($entry['visible'] ?? true) === false) {
            $head .= ', \'visible\' => false';
        }
        $config = $entry['config'] ?? [];
        if ($config === []) {
            return [$head . '],'];
        }
        $lines = [$head . ', \'config\' => ['];
        foreach ($config as $key => $value) {
            $literal = ($key === 'format' && is_string($value) && in_array($value, self::FORMATS, true))
                ? array_search($value, self::FORMATS, true) : self::literal_of($value);
            $lines[] = '        ' . self::quote($key) . ' => ' . $literal . ',';
        }
        $lines[] = '    ]],';
        return $lines;
    }

    /**
     * The PHP literal of a value of the grammar.
     *
     * @param mixed $value A scalar, null or an array of those.
     * @return string
     */
    private static function literal_of(mixed $value): string {
        if (is_array($value)) {
            $items = [];
            $list = array_is_list($value);
            foreach ($value as $key => $item) {
                $items[] = ($list ? '' : (is_int($key) ? (string)$key : self::quote($key)) . ' => ') . self::literal_of($item);
            }
            return '[' . implode(', ', $items) . ']';
        }
        return match (true) {
            is_string($value) => self::quote($value),
            $value === null => 'null',
            is_bool($value) => $value ? 'true' : 'false',
            default => var_export($value, true),
        };
    }

    /**
     * A single-quoted PHP string: every backslash and quote escaped, so no text ends the string or the file early.
     *
     * @param string $text The text.
     * @return string
     */
    public static function quote(string $text): string {
        return "'" . str_replace(['\\', "'"], ['\\\\', "\\'"], $text) . "'";
    }

    /**
     * The header of a generated file, as the other generated policy files have one.
     *
     * @param string $environment The normalised environment.
     * @return string[]
     */
    private static function header(string $environment): array {
        return [
            '<?php',
            '// This file is part of Moodle - https://moodle.org/',
            '//',
            '// Moodle is free software: you can redistribute it and/or modify',
            '// it under the terms of the GNU General Public License as published by',
            '// the Free Software Foundation, either version 3 of the License, or',
            '// (at your option) any later version.',
            '//',
            '// Moodle is distributed in the hope that it will be useful,',
            '// but WITHOUT ANY WARRANTY; without even the implied warranty of',
            '// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the',
            '// GNU General Public License for more details.',
            '//',
            '// You should have received a copy of the GNU General Public License',
            '// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.',
            '',
            '/**',
            ' * Configuration as Code initial Dashboard and My courses page generated by tool_configascode.',
            ' *',
            ' * Environment: ' . $environment,
            ' * Generated at: ' . date('Y-m-d H:i:s'),
            ' * Applied when a site is installed and by "Apply initial settings"; read as text, never included.',
            ' *',
            ' * @package     tool_configascode',
            ' * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later',
            ' */',
            '',
            '// Coding standards ignored: the plugin reads this file as text.',
            '// phpcs:disable',
            "defined('MOODLE_INTERNAL') || die();",
            '',
        ];
    }
}
