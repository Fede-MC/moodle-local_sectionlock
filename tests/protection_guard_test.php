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
 * Tests for the request guard of the activity protection.
 *
 * @package    local_sectionlock
 * @copyright  2026 Federico Maximiliano Centurion
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_sectionlock\protection_guard
 */
final class protection_guard_test extends \advanced_testcase {
    /** @var \stdClass course */
    protected $course;
    /** @var \stdClass a forum */
    protected $forum;
    /** @var \stdClass a page */
    protected $page;

    /**
     * Protection on in every course, forums can still be created, a teacher logged in.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('protectmode', protection::MODE_ALL, 'local_sectionlock');
        set_config('protectallowcreate', 'forum', 'local_sectionlock');
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course(['numsections' => 2]);
        $this->forum = $generator->create_module('forum', ['course' => $this->course->id, 'section' => 1]);
        $this->page = $generator->create_module('page', ['course' => $this->course->id, 'section' => 1]);
        $this->setUser($generator->create_and_enrol($this->course, 'editingteacher'));
        protection::reset_caches();
        manager::reset_caches();
    }

    /**
     * Clean the request parameters after each test.
     */
    protected function tearDown(): void {
        $_GET = [];
        $_POST = [];
        parent::tearDown();
    }

    /**
     * course/mod.php: delete is stopped, creating an allowed type is not.
     */
    public function test_mod(): void {
        $_GET = ['delete' => (string)$this->forum->cmid];
        $this->assertEquals($this->course->id, protection_guard::check_script('/course/mod.php'));

        $_GET = ['add' => 'forum', 'id' => (string)$this->course->id, 'section' => '1'];
        $this->assertNull(protection_guard::check_script('/course/mod.php'));

        $_GET = ['add' => 'page', 'id' => (string)$this->course->id, 'section' => '1'];
        $this->assertEquals($this->course->id, protection_guard::check_script('/course/mod.php'));
    }

    /**
     * course/modedit.php: opening the settings of a page leads to the instructions page,
     * a submitted form is stopped instead.
     */
    public function test_modedit(): void {
        $_GET = ['update' => (string)$this->page->cmid];
        $this->assertEquals($this->course->id, protection_guard::check_script('/course/modedit.php'));
        $this->assertInstanceOf(\moodle_url::class, protection_guard::$redirect);
        $this->assertSame(protection_guard::STOP_LIMITED, protection_guard::$reason);

        $_POST = ['update' => (string)$this->page->cmid, 'name' => 'x'];
        $this->assertEquals($this->course->id, protection_guard::check_script('/course/modedit.php'));
        $this->assertNull(protection_guard::$redirect);

        $_GET = ['update' => (string)$this->forum->cmid];
        $_POST = [];
        $this->assertNull(protection_guard::check_script('/course/modedit.php'));
    }

    /**
     * course/format/update.php: the ids array is read.
     */
    public function test_format_update(): void {
        $_POST = ['action' => 'cm_delete', 'ids' => [(string)$this->forum->cmid]];
        $this->assertEquals($this->course->id, protection_guard::check_script('/course/format/update.php'));
    }
}
