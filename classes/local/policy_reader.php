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
use tool_configascode\presetshelper;

/**
 * Reads what the deployed policy files of an environment declare, without running them.
 *
 * The export page starts a new export from the choices of the files already deployed, and {@see declared_policy}
 * only knows the environment the current request loaded, so the files are read here as text: tokenised, never
 * included or evaluated. Only the plugin's policy/ directory is read, the environment is validated before any file
 * is opened, and a file over {@see self::MAX_FILE_SIZE} is not tokenised.
 *
 * Understood exactly: in a forced file `$CFG->name = literal;`, `$CFG->forced_plugin_settings['p']['n'] = literal;`
 * and the converter's denylist block; in an initial file `$defaults['p']['n'] = literal;` ('moodle' for core) and the
 * blocks of the initial plugin lists ({@see self::INITIAL_LISTS}); in both the guard and the require of the layer's
 * common file. A literal is a string without interpolation or escape
 * sequences other than single quotes' own, a decimal integer or float with an optional minus, true, false or null;
 * and in an initial file also a short array of those, one level deep, in the form {@see initial_value} knows for the
 * setting. Anything else is an unread line: its line number and, when the left-hand side can be told, the setting name, never
 * its value. An assignment {@see presetshelper::classify()} refuses (a secret, a theme, this plugin, a bootstrap key,
 * a path) is unread too, so its value never leaves this class.
 *
 * From the first statement that can end the file early or opens a block the reader does not follow (a return outside a
 * function, an exit or die other than the guard, a goto, the alternative syntax of a control structure), every line is
 * unread: a later assignment may never run, and is never an entry.
 *
 * @package     tool_configascode
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class policy_reader {
    /** The largest policy file read, in bytes; a generated policy of every setting of a site is far below it. */
    public const MAX_FILE_SIZE = 2097152;

    /** The forced layer: policy/<environment>.php and common.php. */
    public const LAYER_FORCED = 'forced';

    /** The initial layer: policy/<environment>.initial.php and common.initial.php. */
    public const LAYER_INITIAL = 'initial';

    /** The guard every policy starts with, as tokens joined by one space. */
    private const GUARD = "defined ( 'TOOL_CONFIGASCODE_APPLYPOLICY_INCLUDED' ) || defined ( 'MOODLE_INTERNAL' ) || die ( ) ;";

    /** The line handing the denylist to this plugin, as tokens joined by one space ("\n" is the token's own text). */
    private const DENYLIST_IMPLODE = "\$CFG -> forced_plugin_settings [ 'tool_configascode' ] [ 'plugindenylist' ] = "
        . "implode ( \"\\n\" , \$denylist ) ;";

    /**
     * The variables of the initial plugin lists, by the key of the file's result that holds each list's entries.
     *
     * Plain local variables, never handed to $CFG: core includes an initial file through local/defaults.php, where they
     * do nothing; only {@see \tool_configascode\task\apply_initial_plugins_task} reads them, from the text.
     */
    public const INITIAL_LISTS = ['allowlist' => '$initialallowlist', 'denylist' => '$initialdenylist'];

    /**
     * An entry an initial list may hold, as text: a component or, in the allowlist only, a type wildcard ('mod_*'); the
     * denylist refuses the wildcard where it reads the entry. Whether the type is known, the
     * name valid and the wildcard allowed is {@see \tool_configascode\plugin_allowlist}'s parsing, as for the settings.
     */
    private const LIST_ENTRY = '/^[a-z][a-z0-9]*_(?:[a-z0-9_]+|\*)$/D';

    /**
     * The functions a contained expression may call by their plain name, each with one argument: on any value the
     * grammar builds (a string, a number, a boolean or null) each returns a scalar, and none writes an argument, calls
     * back or throws. getenv() is admitted apart, with a string literal: without its name it returns an array.
     */
    private const READ_CALLS = ['boolval', 'floatval', 'intval', 'strval'];

    /** The names a contained expression may read without a call: they are always defined. */
    private const PLAIN_NAMES = ['false', 'null', 'true'];

    /**
     * The operators a contained expression may use, none of which writes, calls or throws on a scalar: a comparison, a
     * logical operator, null coalescing, concatenation and a scalar cast. Arithmetic is not among them: a non-numeric
     * string or a zero divisor throws, so '-' is admitted only as the sign of a number literal. The ternary's '?' and ':'
     * are read apart, by {@see self::is_contained_expression()}.
     */
    private const OPERATORS = [
        '!', '.', '<', '>', T_BOOLEAN_AND, T_BOOLEAN_OR, T_LOGICAL_AND, T_LOGICAL_OR, T_LOGICAL_XOR, T_COALESCE,
        T_IS_EQUAL, T_IS_NOT_EQUAL, T_IS_IDENTICAL, T_IS_NOT_IDENTICAL, T_IS_SMALLER_OR_EQUAL, T_IS_GREATER_OR_EQUAL,
        T_SPACESHIP, T_INT_CAST, T_BOOL_CAST, T_DOUBLE_CAST, T_STRING_CAST,
    ];

    /**
     * The most tokens a contained expression may hold. The parser builds a chain of '&&' or '?:' of any length, but
     * compiling one of some ten thousand terms exhausts the C stack, a fatal error that ends core's include; a value
     * written by hand stays far below this.
     */
    private const MAX_CONTAINED_TOKENS = 200;

    /** Tokens of text outside PHP: an open or close tag, inline HTML. */
    private const TAGS = [T_OPEN_TAG, T_OPEN_TAG_WITH_ECHO, T_CLOSE_TAG, T_INLINE_HTML];

    /** Moodle's own guard, which stops nothing in an initial file: core includes it after defining the constant. */
    private const MOODLE_GUARDS = [
        "defined ( 'MOODLE_INTERNAL' ) || die ( ) ;",
        "defined ( 'MOODLE_INTERNAL' ) || die ;",
    ];

    /** Control structures that can open an alternative-syntax block, ':' following their header. */
    private const BLOCK_KEYWORDS = [T_IF, T_ELSEIF, T_WHILE, T_FOR, T_FOREACH, T_SWITCH, T_DECLARE];

    /** A name that may be shown for an unread line. */
    private const SHOWN_NAME = '/^[A-Za-z0-9_\/]{1,200}$/D';

    /** A decimal integer without leading zeros or separators, as format_value() writes one. */
    private const INTEGER = '/^(0|[1-9][0-9]{0,17})$/D';

    /** A decimal float without exponent or separators. */
    private const FLOAT = '/^[0-9]{1,18}\.[0-9]{1,18}$/D';

    /** @var presetshelper The rules every read assignment goes through. */
    protected presetshelper $rules;

    /** @var ?array The admin settings by 'plugin/name', once an array needed them. */
    private ?array $settings = null;

    /**
     * A reader that judges every assignment with the given rules.
     *
     * @param presetshelper $rules The converter whose {@see presetshelper::classify()} decides; the export table passes
     *     the one that reads its source, so both see the same admin tree.
     */
    public function __construct(presetshelper $rules) {
        $this->rules = $rules;
    }

    /**
     * A reader of the same files that keeps nothing read before: what is saved adds settings, which say what an array
     * means.
     *
     * @param presetshelper $rules Rules built now.
     * @return static
     */
    public function fresh(presetshelper $rules): static {
        $copy = clone $this;
        $copy->rules = $rules;
        $copy->settings = null;
        return $copy;
    }

    /**
     * Reads the four files of an environment: its forced file, common.php, its initial file and common.initial.php.
     *
     * @param string $environment The environment name, validated as the export page validates it.
     * @return array An array with 'environment' (the normalised name) and 'files', keyed 'env', 'common', 'envinitial'
     *     and 'commoninitial', each an array with 'file' (base name), 'layer' (a LAYER_ constant), 'exists' (bool),
     *     'entries' (by 'plugin/name', each with 'plugin' ('none' for core), 'name', 'value' (string, as the
     *     configuration table holds it: true '1', false '0', null ''), 'php' (the literal's PHP value) and 'line'),
     *     'beforecommon' (string[], keys of the entries assigned above the require of the common file, which the
     *     common file then overwrites), 'denylist' (line numbers by component: in a forced file the converter's block,
     *     in an initial file the initial denylist), 'haslist' (bool: a forced file hands this plugin a list with the
     *     converter's block, an initial file starts its initial denylist; an empty one included), 'allowlist' and
     *     'hasallowlist' (the same for the initial allowlist; an initial file only) and 'unread' (list of 'line', 0 for
     *     the whole file, 'name', ?string 'plugin/name', 'denylist', or the name of an initial list's variable without
     *     its '$', and, for a line of an initial file that was parsed, 'contained', bool: it can change nothing but that
     *     setting or that list).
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

        $initial = helper::INITIAL_SUFFIX;
        return [
            'environment' => $environment,
            'files' => [
                'env' => $this->read_file($environment . '.php', self::LAYER_FORCED, 'common.php'),
                'common' => $this->read_file('common.php', self::LAYER_FORCED, null),
                'envinitial' => $this->read_file($environment . $initial, self::LAYER_INITIAL, 'common' . $initial),
                'commoninitial' => $this->read_file('common' . $initial, self::LAYER_INITIAL, null),
            ],
        ];
    }

    /**
     * The directory holding the policies: the plugin's policy/ directory.
     *
     * @return string
     */
    protected function policy_directory(): string {
        return dirname(__DIR__, 2) . '/policy';
    }

    /**
     * Reads one file of the policy directory.
     *
     * @param string $filename Base name, built from a validated environment.
     * @param string $layer A LAYER_ constant.
     * @param ?string $commonfile The common file an environment's file may require, null for a common file.
     * @return array One file of {@see self::read()}'s result.
     */
    private function read_file(string $filename, string $layer, ?string $commonfile): array {
        $result = ['file' => $filename, 'layer' => $layer, 'exists' => false, 'entries' => [], 'beforecommon' => [],
            'denylist' => [], 'haslist' => false, 'allowlist' => [], 'hasallowlist' => false, 'unread' => []];
        $directory = realpath($this->policy_directory());
        $path = $this->policy_directory() . '/' . $filename;
        if ($directory === false || !is_file($path)) {
            return $result;
        }
        $result['exists'] = true;

        // A link out of the directory, a file too large to tokenise, or one that does not parse (core's include of it
        // throws before its first line runs) is not read at all.
        $real = realpath($path);
        $size = ($real === false) ? false : filesize($real);
        $text = ($real === false || dirname($real) !== $directory || $size === false || $size > self::MAX_FILE_SIZE)
            ? false : file_get_contents($real);
        if ($text === false || !self::parses($text)) {
            $result['unread'][] = ['line' => 0, 'name' => null];
            return $result;
        }

        $denylist = ['entries' => [], 'handed' => false];
        $stopped = false;
        foreach (self::statements($text) as $statement) {
            $stopped = $stopped || self::stops_reading($statement, $layer);
            if ($stopped) {
                [$target] = self::assignment_target($statement);
                $result['unread'][] = ['line' => $statement[0][2], 'name' => self::shown_name($statement, $target)];
                continue;
            }
            $this->read_statement($statement, $layer, $commonfile, $result, $denylist);
        }
        // Without the implode line the denylist reaches nothing, so its entries are not what the file declares.
        if (!$denylist['handed']) {
            foreach ($denylist['entries'] as $line) {
                $result['unread'][] = ['line' => $line, 'name' => 'denylist'];
            }
        }
        usort($result['unread'], fn(array $a, array $b): int => $a['line'] <=> $b['line']);
        return $result;
    }

    /**
     * Whether PHP text parses. A compile error the parser does not see (two unparenthesised ternaries) is refused where
     * an expression is judged, {@see self::is_contained_expression()}.
     *
     * @param string $text PHP text.
     * @return bool
     */
    private static function parses(string $text): bool {
        try {
            token_get_all($text, TOKEN_PARSE);
            return true;
        } catch (\CompileError $e) {
            return false;
        }
    }

    /**
     * Splits PHP text into statements of significant tokens, each token [id, text, line].
     *
     * A statement ends at ';' or at the '}' that closes its outermost brace; text outside PHP (inline HTML, an open or
     * close tag after the first) is a statement of its own, which no shape matches.
     *
     * Shared with {@see dashboard_file}, which reads the Dashboard file with the same statements.
     *
     * @param string $text PHP text.
     * @return array List of statements.
     */
    public static function statements(string $text): array {
        $statements = [];
        $current = [];
        $depth = 0;
        $line = 1;
        foreach (token_get_all($text) as $index => $token) {
            $id = is_array($token) ? $token[0] : $token;
            $tokentext = is_array($token) ? $token[1] : $token;
            $line = is_array($token) ? $token[2] : $line;
            if (in_array($id, [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true) || ($id === T_OPEN_TAG && $index === 0)) {
                $line += substr_count($tokentext, "\n");
                continue;
            }
            if (in_array($id, self::TAGS, true)) {
                if ($current) {
                    $statements[] = $current;
                }
                $statements[] = [[$id, $tokentext, $line]];
                $current = [];
                $depth = 0;
                continue;
            }
            $current[] = [$id, $tokentext, $line];
            if (in_array($id, ['(', '[', '{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true)) {
                $depth++;
            } else if (in_array($id, [')', ']', '}'], true)) {
                $depth = max(0, $depth - 1);
            }
            if ($depth === 0 && ($id === ';' || $id === '}')) {
                $statements[] = $current;
                $current = [];
            }
        }
        if ($current) {
            $statements[] = $current;
        }
        return $statements;
    }

    /**
     * The name an unread line may be shown with: 'plugin/name' of the setting it assigns, when it can be told, or
     * 'denylist' for a statement of the variable the converter's denylist block builds.
     *
     * @param array $statement Tokens of the statement.
     * @param ?array $target The target of {@see self::assignment_target()}.
     * @return ?string
     */
    private static function shown_name(array $statement, ?array $target): ?string {
        if ($statement[0][1] === '$denylist') {
            return 'denylist';
        }
        if (in_array($statement[0][1], self::INITIAL_LISTS, true)) {
            return substr($statement[0][1], 1);
        }
        $name = ($target === null) ? null : $target['plugin'] . '/' . $target['name'];
        return ($name !== null && preg_match(self::SHOWN_NAME, $name) === 1) ? $name : null;
    }

    /**
     * Whether nothing from a statement on can be read as unconditional.
     *
     * True for an exit or die anywhere but in the guard; for a return, goto or throw outside every function body, in a
     * block or not (a throw ends core's include of the file as a return does); for a control structure in its
     * alternative syntax, whose body the statement splitting cannot hold together; and for a statement a tag cut short
     * (left open, or not ended by ';' or '}'), whose block or body goes on past the tag: what follows the tag may be
     * conditional, or the body of a loop.
     *
     * @param array $statement Tokens of the statement.
     * @param string $layer A LAYER_ constant.
     * @return bool
     */
    private static function stops_reading(array $statement, string $layer): bool {
        $joined = implode(' ', array_column($statement, 1));
        if ($joined === self::GUARD || ($layer === self::LAYER_INITIAL && in_array($joined, self::MOODLE_GUARDS, true))) {
            return false;
        }
        $ids = array_column($statement, 0);
        $opened = count(array_intersect($ids, ['(', '[', '{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES]));
        $closed = count(array_intersect($ids, [')', ']', '}']));
        $tag = count($ids) === 1 && in_array($ids[0], self::TAGS, true);
        if (!$tag && ($opened > $closed || !in_array(end($ids), [';', '}'], true))) {
            return true;
        }
        $braces = [];
        $function = false;
        foreach ($ids as $position => $id) {
            if ($id === T_EXIT) {
                return true;
            }
            if (in_array($id, [T_RETURN, T_GOTO, T_THROW], true) && !in_array(true, $braces, true)) {
                return true;
            }
            if ($id === T_ELSE && ($ids[$position + 1] ?? null) === ':') {
                return true;
            }
            if (in_array($id, self::BLOCK_KEYWORDS, true) && self::token_after_header($ids, $position) === ':') {
                return true;
            }
            if ($id === T_FUNCTION) {
                $function = true;
            } else if (in_array($id, ['{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true)) {
                $braces[] = $function;
                $function = false;
            } else if ($id === '}') {
                array_pop($braces);
            }
        }
        return false;
    }

    /**
     * The id of the token after the bracketed header that follows a position.
     *
     * @param array $ids Token ids of a statement.
     * @param int $position Position of the keyword before the header.
     * @return int|string|null Null when there is no header or nothing after it.
     */
    private static function token_after_header(array $ids, int $position): int|string|null {
        if (($ids[$position + 1] ?? null) !== '(') {
            return null;
        }
        $depth = 0;
        for ($next = $position + 1; $next < count($ids); $next++) {
            if ($ids[$next] === '(') {
                $depth++;
            } else if ($ids[$next] === ')' && --$depth === 0) {
                return $ids[$next + 1] ?? null;
            }
        }
        return null;
    }

    /**
     * Reads one statement into the file's result: boilerplate, a denylist entry, a setting, or an unread line.
     *
     * @param array $statement Tokens of the statement.
     * @param string $layer A LAYER_ constant.
     * @param ?string $commonfile The common file the file may require.
     * @param array $result The file's result so far.
     * @param array $denylist The denylist block so far: 'entries' (line numbers by component) and 'handed' (whether the
     *     implode line was read).
     * @return void
     */
    private function read_statement(array $statement, string $layer, ?string $commonfile, array &$result, array &$denylist): void {
        $line = $statement[0][2];
        $texts = array_column($statement, 1);
        $joined = implode(' ', $texts);

        if ($joined === self::GUARD || ($layer === self::LAYER_INITIAL && in_array($joined, self::MOODLE_GUARDS, true))) {
            return;
        }
        if ($commonfile !== null && in_array($joined, self::common_requires($commonfile), true)) {
            // Core's loader has included the common initial file already, so a require_once of it does nothing.
            if ($layer !== self::LAYER_INITIAL || $texts[0] !== 'require_once') {
                $result['beforecommon'] = array_keys($result['entries']);
            }
            return;
        }
        if ($layer === self::LAYER_FORCED && $this->read_denylist_statement($statement, $denylist, $result)) {
            return;
        }
        if ($layer === self::LAYER_INITIAL && self::read_initial_list_statement($statement, $result)) {
            return;
        }

        [$target, $length] = self::assignment_target($statement);
        $entry = null;
        if ($target !== null && $target['layer'] === $layer && count($statement) > $length) {
            $entry = $this->read_value(array_slice($statement, $length), $layer, $target['plugin'], $target['name']);
        }
        if ($entry === null) {
            $unread = ['line' => $line, 'name' => self::shown_name($statement, $target)];
            if ($layer === self::LAYER_INITIAL) {
                $unread['contained'] = self::changes_only_its_target($statement);
            }
            $result['unread'][] = $unread;
            return;
        }
        $entry['line'] = $line;
        $result['entries'][$target['plugin'] . '/' . $target['name']] = $entry;
    }

    /**
     * Reads a statement of the converter's denylist block, if it is one.
     *
     * `$denylist = [];` starts the block (an entry before it is dropped by it, so it is unread), `$denylist[] = '...';`
     * adds a component, and the implode line hands the list to this plugin: only entries read before it count, and the
     * file's denylist is what it held then.
     *
     * @param array $statement Tokens of the statement.
     * @param array $denylist The block so far, see read_statement().
     * @param array $result The file's result so far.
     * @return bool Whether the statement belongs to the block.
     */
    private function read_denylist_statement(array $statement, array &$denylist, array &$result): bool {
        $texts = array_column($statement, 1);
        $line = $statement[0][2];
        $joined = implode(' ', $texts);
        if ($joined === '$denylist = [ ] ;') {
            foreach ($denylist['entries'] as $dropped) {
                $result['unread'][] = ['line' => $dropped, 'name' => 'denylist'];
            }
            $denylist['entries'] = [];
            return true;
        }
        if ($joined === self::DENYLIST_IMPLODE && !$denylist['handed']) {
            $denylist['handed'] = true;
            $result['denylist'] = $denylist['entries'];
            $result['haslist'] = true;
            return true;
        }
        if (count($statement) !== 6 || array_slice($texts, 0, 4) !== ['$denylist', '[', ']', '='] || $texts[5] !== ';') {
            return false;
        }
        $component = self::string_literal($statement[4]);
        if ($component !== null && self::is_component($component) && !$denylist['handed']) {
            $denylist['entries'][$component] = $line;
        } else {
            $result['unread'][] = ['line' => $line, 'name' => 'denylist'];
        }
        return true;
    }

    /**
     * Reads a statement of an initial plugin list's block, if it is one.
     *
     * `$initialdenylist = [];` starts the list (an entry before it is dropped by it, so it is unread), and
     * `$initialdenylist[] = '...';` adds an entry, read only once the list has started: before that its list depends on
     * what came before. Any other statement whose first token is a list's variable is an unread line of that list. The
     * lists are never run, so where the block stands beside the require of the common file does not matter. The same
     * for `$initialallowlist`.
     *
     * @param array $statement Tokens of the statement.
     * @param array $result The file's result so far.
     * @return bool Whether the statement belongs to a list's block.
     */
    private static function read_initial_list_statement(array $statement, array &$result): bool {
        $variable = $statement[0][1];
        $list = array_search($variable, self::INITIAL_LISTS, true);
        if ($statement[0][0] !== T_VARIABLE || $list === false) {
            return false;
        }
        $has = ($list === 'denylist') ? 'haslist' : 'has' . $list;
        $name = substr($variable, 1);
        $line = $statement[0][2];
        $texts = array_column($statement, 1);
        if (implode(' ', $texts) === $variable . ' = [ ] ;') {
            foreach ($result[$list] as $dropped) {
                $result['unread'][] = ['line' => $dropped, 'name' => $name, 'contained' => true];
            }
            $result[$list] = [];
            $result[$has] = true;
            return true;
        }
        if (count($statement) === 6 && array_slice($texts, 0, 4) === [$variable, '[', ']', '='] && $texts[5] === ';') {
            $entry = self::string_literal($statement[4]);
            // A denylist takes no wildcard, as plugin_allowlist's parsing of the setting: one there is an unread line.
            $refused = ($list === 'denylist') && ($entry !== null) && str_ends_with($entry, '_*');
            if ($entry !== null && !$refused && preg_match(self::LIST_ENTRY, $entry) === 1 && $result[$has]) {
                $result[$list][$entry] = $line;
                return true;
            }
        }
        $result['unread'][] = ['line' => $line, 'name' => $name, 'contained' => self::changes_only_its_list($statement)];
        return true;
    }

    /**
     * Whether a statement of an initial list's variable can change nothing but that list: `$list = ` or `$list[] = `
     * followed by an expression {@see self::is_contained_expression()} admits.
     *
     * @param array $statement Tokens of one statement whose first token is a list's variable.
     * @return bool
     */
    private static function changes_only_its_list(array $statement): bool {
        $texts = array_column($statement, 1);
        $equals = (($texts[1] ?? null) === '[' && ($texts[2] ?? null) === ']') ? 3 : 1;
        if (($texts[$equals] ?? null) !== '=') {
            return false;
        }
        return self::is_contained_expression(array_slice($statement, $equals + 1));
    }

    /**
     * The statements that include a layer's common file, as tokens joined by one space.
     *
     * @param string $commonfile Base name of the common file.
     * @return string[]
     */
    private static function common_requires(string $commonfile): array {
        $file = var_export('/' . $commonfile, true);
        $requires = [];
        foreach (['require', 'require_once'] as $keyword) {
            $requires[] = "{$keyword} ( __DIR__ . {$file} ) ;";
            $requires[] = "{$keyword} __DIR__ . {$file} ;";
        }
        return $requires;
    }

    /**
     * The setting an assignment's left-hand side names, and how many tokens it takes up to and including '='.
     *
     * @param array $statement Tokens of the statement.
     * @return array An array of the target (with 'layer', 'plugin' ('none' for core) and 'name') or null, and a length.
     */
    private static function assignment_target(array $statement): array {
        $texts = array_column($statement, 1);
        $ids = array_column($statement, 0);
        if (count($texts) >= 4 && $texts[0] === '$CFG' && $ids[1] === T_OBJECT_OPERATOR && $ids[2] === T_STRING) {
            if ($texts[2] !== 'forced_plugin_settings' || ($texts[3] ?? null) === '=') {
                $target = ['layer' => self::LAYER_FORCED, 'plugin' => 'none', 'name' => $texts[2]];
                return [$target, ($texts[3] === '=') ? 4 : PHP_INT_MAX];
            }
            [$plugin, $name, $end] = self::two_subscripts($statement, 3);
            $known = $plugin !== null && $plugin !== 'none' && $plugin !== 'moodle';
            $target = ($plugin === null) ? null : ['layer' => self::LAYER_FORCED, 'plugin' => $plugin, 'name' => $name];
            return [$target, ($known && ($texts[$end] ?? null) === '=') ? $end + 1 : PHP_INT_MAX];
        }
        if (count($texts) >= 2 && $texts[0] === '$defaults') {
            [$plugin, $name, $end] = self::two_subscripts($statement, 1);
            if ($plugin === null) {
                return [null, PHP_INT_MAX];
            }
            $core = ($plugin === 'moodle');
            $target = ['layer' => self::LAYER_INITIAL, 'plugin' => $core ? 'none' : $plugin, 'name' => $name];
            return [$target, ($plugin !== 'none' && ($texts[$end] ?? null) === '=') ? $end + 1 : PHP_INT_MAX];
        }
        return [null, PHP_INT_MAX];
    }

    /**
     * Whether a statement of an initial file can change nothing but the setting it assigns: $defaults['x']['y'] =
     * followed by an expression {@see self::is_contained_expression()} admits.
     *
     * @param array $statement Tokens of one statement.
     * @return bool
     */
    private static function changes_only_its_target(array $statement): bool {
        if ($statement[0][1] !== '$defaults') {
            return false;
        }
        [$plugin, , $end] = self::two_subscripts($statement, 1);
        if ($plugin === null || ($statement[$end][1] ?? null) !== '=') {
            return false;
        }
        return self::is_contained_expression(array_slice($statement, $end + 1));
    }

    /**
     * Whether an expression, the right side of an assignment, can neither change anything nor end core's include of the
     * file, whatever the environment holds. A closed grammar, not a list of effects: scalar literals, the PLAIN_NAMES,
     * getenv() of a string literal, a function of READ_CALLS with one argument, the sign of a number, the OPERATORS,
     * parentheses that group and one ternary at each depth (two unparenthesised ones do not compile), in at most
     * MAX_CONTAINED_TOKENS tokens. Anything else (a
     * variable, an array, a constant, arithmetic, any other call) is refused, since each can write, call or throw for
     * some value, and a throw ends the include while the reader would apply the lines after it. The one test of both
     * {@see self::changes_only_its_target()} and {@see self::changes_only_its_list()}.
     *
     * @param array $tokens Tokens of the expression, with or without its ';'.
     * @return bool
     */
    private static function is_contained_expression(array $tokens): bool {
        if ((end($tokens)[1] ?? null) === ';') {
            array_pop($tokens);
        }
        $tokens = array_values($tokens);
        if (count($tokens) > self::MAX_CONTAINED_TOKENS) {
            return false;
        }
        $ternaries = [0];
        $afteroperand = false;
        foreach ($tokens as $index => [$id, $text]) {
            $next = $tokens[$index + 1][0] ?? null;
            if (in_array($id, [T_CONSTANT_ENCAPSED_STRING, T_LNUMBER, T_DNUMBER], true)) {
                $afteroperand = true;
            } else if (in_array($id, [T_STRING, T_NAME_FULLY_QUALIFIED], true)) {
                $plain = $id === T_STRING && in_array(strtolower($text), self::PLAIN_NAMES, true);
                if (($next === '(') ? !self::is_read_call($tokens, $index) : !$plain) {
                    return false;
                }
                $afteroperand = $next !== '(';
            } else if ($id === '(') {
                // After a literal or a result, a '(' calls it.
                if ($afteroperand) {
                    return false;
                }
                $ternaries[] = 0;
            } else if ($id === ')') {
                array_pop($ternaries);
                $afteroperand = true;
            } else if ($id === '-') {
                if ($afteroperand || !in_array($next, [T_LNUMBER, T_DNUMBER], true)) {
                    return false;
                }
            } else if ($id === '?') {
                // One ternary at each depth: two unparenthesised ones do not compile.
                if ($ternaries[count($ternaries) - 1] !== 0) {
                    return false;
                }
                $ternaries[count($ternaries) - 1] = 1;
                $afteroperand = false;
            } else if ($id === ':') {
                // A colon closes the ternary its depth opened; any other names an argument (intval(true: 1)), which
                // throws for every name a function of READ_CALLS does not declare.
                if ($ternaries[count($ternaries) - 1] !== 1) {
                    return false;
                }
                $ternaries[count($ternaries) - 1] = 2;
                $afteroperand = false;
            } else if (in_array($id, self::OPERATORS, true)) {
                $afteroperand = false;
            } else {
                return false;
            }
        }
        // The file parses, so the expression is not empty and its parentheses match.
        return true;
    }

    /**
     * Whether the name at a position, followed by '(', calls getenv() with a string literal alone or a function of
     * READ_CALLS with an argument, and the function runs on this server: one its disable_functions lists is undefined,
     * and calling it throws.
     *
     * @param array $tokens Tokens of the expression.
     * @param int $index Position of the name.
     * @return bool
     */
    private static function is_read_call(array $tokens, int $index): bool {
        $name = strtolower(ltrim($tokens[$index][1], '\\'));
        $argument = $tokens[$index + 2][0] ?? null;
        if (!static::function_runs($name)) {
            return false;
        }
        if ($name === 'getenv') {
            // A literal that only begins the argument ('x' ? null : null) can make it null, and getenv(null) returns
            // an array.
            return $argument === T_CONSTANT_ENCAPSED_STRING && ($tokens[$index + 3][0] ?? null) === ')';
        }
        return in_array($name, self::READ_CALLS, true) && $argument !== ')';
    }

    /**
     * Whether a function is defined in this process: PHP 8 leaves a function the server's disable_functions lists
     * undefined. A function disabled only in the other SAPI (the web server's php.ini against the command line's) is
     * not seen here, though core includes the file in both; the README asks for one list in both.
     *
     * @param string $name Function name, lower case.
     * @return bool
     */
    protected static function function_runs(string $name): bool {
        return function_exists($name);
    }

    /**
     * Two string subscripts, `['p']['n']`, from a position of a statement.
     *
     * @param array $statement Tokens of the statement.
     * @param int $start Position of the first '['.
     * @return array The plugin and the name (both null when the subscripts are not two string literals), and the
     *     position after the second ']'.
     */
    private static function two_subscripts(array $statement, int $start): array {
        $texts = array_column($statement, 1);
        if (
            ($texts[$start] ?? null) !== '[' || ($texts[$start + 2] ?? null) !== ']'
            || ($texts[$start + 3] ?? null) !== '[' || ($texts[$start + 5] ?? null) !== ']'
        ) {
            return [null, null, PHP_INT_MAX];
        }
        $plugin = self::string_literal($statement[$start + 1]);
        $name = self::string_literal($statement[$start + 4]);
        if ($plugin === null || $name === null) {
            return [null, null, PHP_INT_MAX];
        }
        return [$plugin, $name, $start + 6];
    }

    /**
     * Reads the right-hand side of an assignment: one literal and ';', which the rules do not refuse.
     *
     * An array is judged by its keys and values together, and read only when it is the form of the setting it names.
     *
     * @param array $tokens Tokens after '='.
     * @param string $layer A LAYER_ constant.
     * @param string $plugin Plugin name, 'none' for core.
     * @param string $name Setting name.
     * @return ?array The entry ('plugin', 'name', 'value', 'php'), or null when the line is unread.
     */
    private function read_value(array $tokens, string $layer, string $plugin, string $name): ?array {
        if (end($tokens)[1] !== ';') {
            return null;
        }
        $expression = array_slice($tokens, 0, -1);
        $literal = self::literal($expression)
            ?? (($layer === self::LAYER_INITIAL) ? self::array_literal($expression) : null);
        if ($literal === null) {
            return null;
        }
        [$php] = $literal;
        $judged = is_array($php) ? implode(',', array_merge(array_keys($php), array_values($php)))
            : initial_value::to_stored(null, $php);
        if ($this->rules->classify($plugin, $name, $judged)['refusal'] !== null) {
            return null;
        }
        $value = is_array($php) ? initial_value::to_stored($this->setting($plugin, $name), $php) : $judged;
        if ($value === null) {
            return null;
        }
        return ['plugin' => $plugin, 'name' => $name, 'value' => $value, 'php' => $php];
    }

    /**
     * The admin setting of a name, which says what an array of an initial file means.
     *
     * Read once, and only for a holder of moodle/site:config, as {@see presetshelper} reads the tree's classes; for
     * anyone else there is none and every array is an unread line.
     *
     * @param string $plugin Plugin name, 'none' for core.
     * @param string $name Setting name.
     * @return ?\admin_setting
     */
    private function setting(string $plugin, string $name): ?\admin_setting {
        $this->settings ??= has_capability('moodle/site:config', \context_system::instance()) ? initial_value::settings() : [];
        return $this->settings[$plugin . '/' . $name] ?? null;
    }

    /**
     * The PHP value of a short array of literals, one level deep: `[]`, `['a', 'b']` or `['a' => 1]`.
     *
     * @param array $tokens The tokens of the expression.
     * @return ?array The array in a one-element array, as literal() returns a value, or null.
     */
    private static function array_literal(array $tokens): ?array {
        $count = count($tokens);
        if ($count < 2 || $tokens[0][0] !== '[' || $tokens[$count - 1][0] !== ']') {
            return null;
        }
        $items = [[]];
        foreach (array_slice($tokens, 1, -1) as $token) {
            if ($token[0] === ',') {
                $items[] = [];
            } else {
                $items[count($items) - 1][] = $token;
            }
        }
        // The empty array, or a trailing comma.
        if (end($items) === []) {
            array_pop($items);
        }
        $array = [];
        foreach ($items as $item) {
            $arrow = array_search(T_DOUBLE_ARROW, array_column($item, 0), true);
            $key = null;
            if ($arrow !== false) {
                $key = self::literal(array_slice($item, 0, $arrow));
                if ($key === null || !(is_int($key[0]) || is_string($key[0]))) {
                    return null;
                }
                $item = array_slice($item, $arrow + 1);
            }
            $value = self::literal($item);
            if ($value === null || !is_scalar($value[0])) {
                return null;
            }
            if ($key === null) {
                $array[] = $value[0];
            } else {
                $array[$key[0]] = $value[0];
            }
        }
        return [$array];
    }

    /**
     * The PHP value of a literal of one or two tokens.
     *
     * Shared with {@see dashboard_file}, whose scalars are these literals.
     *
     * @param array $tokens The tokens of the expression.
     * @return ?array The value in a one-element array (so a null literal is told from no literal), or null.
     */
    public static function literal(array $tokens): ?array {
        $sign = '';
        if (count($tokens) === 2 && $tokens[0][1] === '-') {
            $sign = '-';
            array_shift($tokens);
        }
        if (count($tokens) !== 1) {
            return null;
        }
        [$id, $text] = $tokens[0];
        if ($id === T_LNUMBER && preg_match(self::INTEGER, $text) === 1) {
            return [(int)($sign . $text)];
        }
        if ($id === T_DNUMBER && preg_match(self::FLOAT, $text) === 1) {
            return [(float)($sign . $text)];
        }
        if ($sign !== '') {
            return null;
        }
        if ($id === T_STRING) {
            return match (strtolower($text)) {
                'true' => [true],
                'false' => [false],
                'null' => [null],
                default => null,
            };
        }
        $string = self::string_literal($tokens[0]);
        return ($string === null) ? null : [$string];
    }

    /**
     * The value of a string literal: single-quoted, or double-quoted without a backslash or a dollar sign.
     *
     * Shared with {@see dashboard_file}.
     *
     * @param array $token One token [id, text, line].
     * @return ?string
     */
    public static function string_literal(array $token): ?string {
        [$id, $text] = $token;
        if ($id !== T_CONSTANT_ENCAPSED_STRING || strlen($text) < 2) {
            return null;
        }
        $inner = substr($text, 1, -1);
        if ($text[0] === "'") {
            // In single quotes only a backslash before a quote or a backslash escapes.
            return preg_replace_callback('/\\\\([\\\\\'])/', fn(array $m): string => $m[1], $inner);
        }
        if ($text[0] === '"' && strpbrk($inner, '\\$') === false) {
            return $inner;
        }
        return null;
    }

    /**
     * Whether a string names a component a denylist may hold: a known plugin type and a valid plugin name.
     *
     * @param string $component Lower-case component.
     * @return bool
     */
    private static function is_component(string $component): bool {
        if (preg_match('/^[a-z][a-z0-9]*_[a-z0-9_]+$/D', $component) !== 1) {
            return false;
        }
        [$type, $name] = \core_component::normalize_component($component);
        return isset(\core_component::get_plugin_types()[$type]) && \core_component::is_valid_plugin_name($type, $name);
    }
}
