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

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * The upload markers that replace a Text block's files in the export.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(dashboard_markers::class)]
#[Group('tool')]
#[Group('tool_configascode')]
final class dashboard_markers_test extends advanced_testcase {
    /**
     * Each way a text references a file becomes a marker, the rest of the text stays as written, and no reference is
     * left; the markers are found again in the text.
     *
     * @param string $text The stored text.
     * @param string $expected The text with markers.
     * @param array $markers The markers' kinds and names.
     */
    #[DataProvider('replace_provider')]
    public function test_replaces_every_reference_by_its_marker(string $text, string $expected, array $markers): void {
        $replaced = dashboard_markers::replace($text);

        $this->assertSame($expected, $replaced['text']);
        $this->assertStringNotContainsString('@@PLUGINFILE@@', $replaced['text']);
        $this->assertSame($markers, array_map(fn(array $m): array => [$m['kind'], $m['name']], $replaced['markers']));
        $this->assertSame(array_column($replaced['markers'], 'text'), dashboard_markers::find($replaced['text']));
    }

    /**
     * Texts with references, the expected text and markers.
     *
     * @return array
     */
    public static function replace_provider(): array {
        $image = dashboard_markers::KIND_IMAGE;
        $file = dashboard_markers::KIND_FILE;
        return [
            'image' => [
                '<p>Hi</p><p><img src="@@PLUGINFILE@@/banner%20one.png?time=1" alt="Banner" width="20"></p>',
                '<p>Hi</p><p>[Image to upload: banner one.png]</p>',
                [[$image, 'banner one.png']],
            ],
            'image without quotes' => [
                '<img alt=x src=@@PLUGINFILE@@/a.png>',
                '[Image to upload: a.png]',
                [[$image, 'a.png']],
            ],
            'link with its text' => [
                '<p>See <a href="@@PLUGINFILE@@/sub/notes.pdf" target="_blank"><b>the notes</b></a>.</p>',
                '<p>See <b>the notes</b> [File to upload: notes.pdf].</p>',
                [[$file, 'notes.pdf']],
            ],
            'style url' => [
                '<div class="x" style="background: url(@@PLUGINFILE@@/bg.png) no-repeat">Hi</div>',
                '<div class="x"> [File to upload: bg.png]Hi</div>',
                [[$file, 'bg.png']],
            ],
            'media source' => [
                "<video controls><source src='@@PLUGINFILE@@/clip.mp4' type='video/mp4'></video>",
                "<video controls><source type='video/mp4'> [File to upload: clip.mp4]</video>",
                [[$file, 'clip.mp4']],
            ],
            'reference in the text' => [
                'Download @@PLUGINFILE@@/data.csv now',
                'Download [File to upload: data.csv] now',
                [[$file, 'data.csv']],
            ],
            'a name with markup' => [
                '<img src="@@PLUGINFILE@@/%3Cb%3E%26%5B1%5D.png">',
                '[Image to upload: &lt;b&gt;&amp;1.png]',
                [[$image, '<b>&1.png']],
            ],
            'a bare placeholder' => [
                'x @@PLUGINFILE@@ y',
                'x [File to upload: unnamed file] y',
                [[$file, 'unnamed file']],
            ],
            'two in one tag and one outside' => [
                '<span data-a="@@PLUGINFILE@@/a.txt" data-b="@@PLUGINFILE@@/b.txt">x</span> @@PLUGINFILE@@/c.txt',
                '<span> [File to upload: a.txt] [File to upload: b.txt]x</span> [File to upload: c.txt]',
                [[$file, 'a.txt'], [$file, 'b.txt'], [$file, 'c.txt']],
            ],
        ];
    }

    /**
     * A text without references is left as it is and holds no marker.
     */
    public function test_leaves_a_text_without_references(): void {
        $text = '<p><img src="https://example.com/a.png"> <a href="/course/view.php?id=2">Course</a></p>';

        $this->assertSame(['text' => $text, 'markers' => []], dashboard_markers::replace($text));
        $this->assertSame([], dashboard_markers::find($text));
    }

    /**
     * A marker's name is the base name of the decoded path, without control or format characters: an encoded slash does
     * not carry a directory into it, and an encoded C1 control or a right-to-left override goes. The control, a plain
     * name, is kept as it is.
     */
    public function test_a_marker_name_is_the_decoded_base_name_without_control_characters(): void {
        $refused = dashboard_markers::replace('<img src="@@PLUGINFILE@@/x%2Fevil%C2%9B%E2%80%AEgnp.png">');
        $this->assertSame('evilgnp.png', $refused['markers'][0]['name']);
        $backslash = dashboard_markers::replace('<a href="@@PLUGINFILE@@/a%5Cback.png">x</a>');
        $this->assertSame('back.png', $backslash['markers'][0]['name']);

        $plain = dashboard_markers::replace('<img src="@@PLUGINFILE@@/folder/banner%20one.png">');
        $this->assertSame('banner one.png', $plain['markers'][0]['name']);
    }

    /**
     * A marker found in a text never carries a control or format character an entity decodes to; the control, a marker
     * without entities, is found as it is written.
     */
    public function test_a_found_marker_holds_no_control_character(): void {
        $found = dashboard_markers::find('<p>[Image to upload: a&#10;b&#x202E;c.png]</p>');
        $this->assertSame(['[Image to upload: abc.png]'], $found);
        $this->assertSame(['[File to upload: a b.png]'], dashboard_markers::find('<p>[File to upload: a b.png]</p>'));
    }

    /**
     * A text holding a byte that is no UTF-8 still gives its markers; the control is the same text without the byte.
     */
    public function test_markers_are_found_in_a_text_that_is_not_utf8(): void {
        $this->assertSame(['[Image to upload: a.png]'], dashboard_markers::find('<p>[Image to upload: a.png]</p>'));
        $this->assertSame(['[Image to upload: a.png]'], dashboard_markers::find('<p>' . chr(255) . '[Image to upload: a.png]</p>'));
    }
}
