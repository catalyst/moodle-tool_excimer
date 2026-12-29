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

namespace tool_excimer;

use PHPUnit\Framework\Attributes\CoversMethod;

/**
 * Units tests for the scriptmetadata class.
 *
 * @package   tool_excimer
 * @author    Jason den Dulk <jasondendulk@catalyst-au.net>
 * @copyright 2022, Catalyst IT
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversMethod(script_metadata::class, 'strip_parameters')]
#[CoversMethod(script_metadata::class, 'get_parameters')]
#[CoversMethod(script_metadata::class, 'get_groupby_value')]
#[CoversMethod(script_metadata::class, 'get_sample_limit')]
#[CoversMethod(script_metadata::class, 'get_normalised_relative_script_path')]
#[CoversMethod(script_metadata::class, 'get_redactable_param_names')]
final class tool_excimer_script_metadata_test extends \advanced_testcase {
    /**
     * Set up before each test
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Tests strip_parameters
     *
     * The plugin supports Moodle versions that ignore PHPUnit attributes, so the provider is iterated directly
     * rather than via #[DataProvider].
     */
    public function test_strip_parameters(): void {
        foreach (self::strip_parameters_provider() as $casename => $case) {
            [$config, $params, $expected] = $case;
            set_config('redact_params', $config, 'tool_excimer');
            script_metadata::init();
            $this->assertEquals($expected, script_metadata::strip_parameters($params), 'Case ' . $casename);
        }
    }

    /**
     * Provider for test_strip_parameters().
     *
     * @return array[]
     */
    public static function strip_parameters_provider(): array {
        return [
            [
                '',
                ['a' => '1', 'b' => 2, 'c' => 3],
                ['a' => '1', 'b' => 2, 'c' => 3],
            ],
            [
                '',
                ['a' => '1', 'sesskey' => 2, 'c' => 3],
                ['a' => '1', 'sesskey' => '', 'c' => 3],
            ],
            [
                '',
                ['a' => '1', 'sesskey' => 2, 'FLAMEME' => 3],
                ['a' => '1', 'sesskey' => ''],
            ],
            [
                'c',
                ['a' => '1', 'sesskey' => 2, 'c' => 3],
                ['a' => '1', 'sesskey' => '', 'c' => ''],
            ],
        ];
    }

    /**
     * Tests get_parameters()
     *
     * The plugin supports Moodle versions that ignore PHPUnit attributes, so the provider is iterated directly
     * rather than via #[DataProvider].
     *
     * In each case, the third provider value ($fallback) marks params that shouldn't be retrieved using $ME.
     */
    public function test_get_parameters(): void {
        global $ME;

        foreach (self::get_parameters_provider() as $casename => $case) {
            [$querystring, $expected, $fallback] = $case;
            $message = 'Case ' . $casename;

            script_metadata::init();

            $globalme = $ME ?? null;
            $ME = 'abc.php?' . $querystring;
            $params = script_metadata::get_parameters(profile::SCRIPTTYPE_WEB);
            if (!$fallback) {
                $this->assertEquals($expected, $params, $message);
            } else {
                $this->assertEquals('', $params, $message);
            }
            $ME = $globalme;

            $serverquerystring = $_SERVER['QUERY_STRING'] ?? null;
            $_SERVER['QUERY_STRING'] = $querystring;
            $params = script_metadata::get_parameters(profile::SCRIPTTYPE_WEB);
            $this->assertEquals($expected, $params, $message);
            $_SERVER['QUERY_STRING'] = $serverquerystring;
        }
    }

    /**
     * Input values for test_get_parameters().
     *
     * @return \string[][]
     */
    public static function get_parameters_provider(): array {
        $args = [
            ['a=1&b=2&c=3', 'a=1&b=2&c=3', false],
            ['a[0]=1', http_build_query(['a' => ['0' => 1]]), false],
            ['a[0][0]=1', http_build_query(['a' => ['0' => ['0' => 1]]]), true],
        ];
        foreach (script_metadata::DENY_LIST as $tobedenied) {
            $args[] = ['a=1&b=2&' . $tobedenied . '=1', 'a=1&b=2', false];
        }
        foreach (script_metadata::REDACT_LIST as $toberedacted) {
            $args[] = ['a=1&b=2&' . $toberedacted . '=1', 'a=1&b=2&' . $toberedacted . '=', false];
        }
        return $args;
    }

    /**
     * Test script_metadata::get_groupby_value().
     *
     * The plugin supports Moodle versions that ignore PHPUnit attributes, so the provider is iterated directly
     * rather than via #[DataProvider].
     */
    public function test_get_groupby_value(): void {
        foreach (self::scriptgroup_value_provider() as $casename => $case) {
            [$request, $pathinfo, $parameters, $expected] = $case;
            script_metadata::init();
            $profile = new profile();
            $profile->set('request', $request);
            $profile->set('pathinfo', $pathinfo);
            $profile->set('parameters', $parameters);
            $group = script_metadata::get_groupby_value($profile);
            $this->assertEquals($expected, $group, 'Case ' . $casename);
        }
    }

    /**
     * Input values for test_get_groupby_value.
     *
     * @return \string[][]
     */
    public static function scriptgroup_value_provider(): array {
        return [
            ['admin/index.php', '', '', 'admin/index.php'],
            ['admin/index.php', '/a/54/c', '', 'admin/index.php/a/x/c'],
            ['admin/index.php', '', 'a=1&b&c=3', 'admin/index.php?a=&b&c='],
            ['admin/index.php', '/1/2/3/', 'a=1&b&c=3', 'admin/index.php/x/x/x/?a=&b&c='],
            ['pluginfile.php', '/', '', 'pluginfile.php/x/xxx'],
            ['pluginfile.php', '/12/mod/book/3242/3/tool.png', '', 'pluginfile.php/x/mod/book/xxx'],
            ['tokenpluginfile.php', '/token/12/user/private/0/image.png', '', 'tokenpluginfile.php/x/x/user/xxx'],
        ];
    }

    /**
     * Tests script_metadata::get_samplelimit().
     *
     * The plugin supports Moodle versions that ignore PHPUnit attributes, so the provider is iterated directly
     * rather than via #[DataProvider].
     */
    public function test_get_sample_limit(): void {
        $this->preventResetByRollback();
        foreach (self::sampling_limit_provider() as $casename => $case) {
            [$limit, $expected] = $case;
            set_config('samplelimit', $limit, 'tool_excimer');
            script_metadata::init();
            $this->assertEquals($expected, script_metadata::get_sample_limit(), 'Case ' . $casename);
        }
    }

    /**
     * Input values for test_get_samplelimit().
     *
     * @return \int[][]
     */
    public static function sampling_limit_provider(): array {
        return [
            [0, 1024],
            [1, 1],
            [1024, 1024],
            [10000, 10000],
            [-1, 1024],
        ];
    }

    /**
     * Tests script_metadata::get_normalised_relative_script_path().
     *
     * The plugin supports Moodle versions that ignore PHPUnit attributes, so the provider is iterated directly
     * rather than via #[DataProvider].
     */
    public function test_get_normalised_relative_script_path(): void {
        foreach (self::relative_script_path_provider() as $casename => $case) {
            [$path, $expected] = $case;
            $message = 'Case ' . $casename;
            script_metadata::init();
            $this->assertEquals($expected, script_metadata::get_normalised_relative_script_path($path, null), $message);
            $this->assertEquals($expected, script_metadata::get_normalised_relative_script_path(null, $path), $message);
        }
    }

    /**
     * Provider for test_get_normalised_relative_script_path().
     * @return \string[][]
     */
    public static function relative_script_path_provider(): array {
        return [
            ['', '/'],
            ['/', '/'],
            ['//', '/'],
            ['///', '/'],
            ['home', 'home'],
            ['/home', 'home'],
            ['home/', 'home'],
            ['/home/', 'home'],
            ['hello/world', 'hello/world'],
            ['/hello/world', 'hello/world'],
            ['/hello/world/', 'hello/world'],
            ['/////hello////world///', 'hello/world'],
            ['/////hello////world/index.php', 'hello/world'],
            ['/////hello////world///index.php', 'hello/world'],
            ['/////hello////world/index.php///', 'hello/world'],
            ['/index.php', '/'],
            ['/my//index.php////', 'my'],
            ['/my//index.php////index.php', 'my'],
            ['/my//index.php////index.php/', 'my'],
            ['/my//index.php////index.php/hello/world?param=value&param2=value', 'my'],
            ['https://example.com//index.php', 'https:/example.com'],
            ['https://example.com/index.php/', 'https:/example.com'],
        ];
    }

    /**
     * Tests get_redactable_param_names().
     *
     * The plugin supports Moodle versions that ignore PHPUnit attributes, so the provider is iterated directly
     * rather than via #[DataProvider].
     */
    public function test_get_redactable_param_names(): void {
        foreach (self::get_redactable_param_names_provider() as $casename => $case) {
            [$config, $expected] = $case;
            set_config('redact_params', $config, 'tool_excimer');
            script_metadata::init();
            $this->assertEquals($expected, script_metadata::get_redactable_param_names(), 'Case ' . $casename);
        }
    }

    /**
     * Provider for test_get_redactable_param_names().
     *
     * @return array[]
     */
    public static function get_redactable_param_names_provider(): array {
        return [
            [
                "extra\nfeeble\n",
                array_merge(script_metadata::REDACT_LIST, ['extra', 'feeble']),
            ],
            [
                "/* multiline \n comment */extra #some comment\n\nfeeble\n",
                array_merge(script_metadata::REDACT_LIST, ['extra', 'feeble']),
            ],
        ];
    }
}
