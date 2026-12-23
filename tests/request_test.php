<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_sectionlock;

/**
 * Tests for the request reader used by the guards.
 *
 * @package    local_sectionlock
 * @copyright  2026 Federico Maximiliano Centurion
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_sectionlock\request
 */
final class request_test extends \advanced_testcase {
    /**
     * Clean the request parameters after each test.
     */
    protected function tearDown(): void {
        $_GET = [];
        $_POST = [];
        parent::tearDown();
    }

    /**
     * Integers: missing, empty and array values give the default; POST wins over GET.
     */
    public function test_int(): void {
        $_GET = ['id' => '12', 'empty' => '', 'list' => ['1']];
        $_POST = ['both' => '5'];
        $_GET['both'] = '7';
        $this->assertSame(12, request::int('id'));
        $this->assertNull(request::int('missing'));
        $this->assertSame(3, request::int('missing', 3));
        $this->assertNull(request::int('empty'));
        $this->assertSame(5, request::int('both'));
        // Older Moodle versions also report the array with debugging(); newer ones refuse it.
        $this->assertNull(request::int('list'));
        $this->resetDebugging();
    }

    /**
     * Text and presence checks.
     */
    public function test_text_and_has(): void {
        $_GET = ['add' => 'forum', 'action' => 'cm_delete', 'zero' => '0'];
        $this->assertTrue(request::has('add'));
        $this->assertFalse(request::has('zero'));
        $this->assertFalse(request::has('missing'));
        $this->assertSame('forum', request::text('add', PARAM_PLUGIN));
        $this->assertSame('cm_delete', request::text('action', PARAM_ALPHANUMEXT));
        $this->assertSame('', request::text('missing', PARAM_ALPHA));
    }

    /**
     * Integer arrays: empty items are skipped and malformed values give an empty array.
     */
    public function test_intarray(): void {
        $_GET = ['ids' => ['3', '', '8'], 'scalar' => '4', 'nested' => [['1']]];
        $this->assertSame([3, 8], request::intarray('ids'));
        $this->assertSame([], request::intarray('missing'));
        $this->assertSame([], request::intarray('scalar'));
        $this->assertDebuggingCalled();
        $this->assertSame([], request::intarray('nested'));
    }

    /**
     * The batch of web service calls can come in the "args" parameter.
     */
    public function test_ajax_requests(): void {
        $_GET = ['args' => json_encode([['methodname' => 'core_courseformat_update_course', 'args' => []]])];
        $requests = request::ajax_requests();
        $this->assertCount(1, $requests);
        $this->assertSame('core_courseformat_update_course', $requests[0]['methodname']);
    }
}
