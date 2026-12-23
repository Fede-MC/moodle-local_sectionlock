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
 * Tests for the request guard of section locks.
 *
 * @package    local_sectionlock
 * @copyright  2026 Federico Maximiliano Centurion
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_sectionlock\guard
 */
final class guard_test extends \advanced_testcase {
    /** @var \stdClass course */
    protected $course;
    /** @var \stdClass forum in the locked section 1 */
    protected $lockedforum;
    /** @var \stdClass forum in the free section 2 */
    protected $freeforum;
    /** @var \stdClass section 1 record */
    protected $lockedsection;

    /**
     * A course whose section 1 is locked for editing teachers, with a teacher logged in.
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course(['numsections' => 3]);
        $this->lockedforum = $generator->create_module('forum', ['course' => $this->course->id, 'section' => 1]);
        $this->freeforum = $generator->create_module('forum', ['course' => $this->course->id, 'section' => 2]);
        $this->lockedsection = $DB->get_record('course_sections', ['course' => $this->course->id, 'section' => 1]);
        $teacherrole = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        manager::set_course_locks($this->course->id, [$this->lockedsection->id => [$teacherrole]]);
        $teacher = $generator->create_and_enrol($this->course, 'editingteacher');
        $this->setUser($teacher);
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
     * Run one of the protected checks of the guard.
     *
     * @param string $method
     * @return \stdClass|null
     */
    protected function run_check(string $method): ?\stdClass {
        $reflection = new \ReflectionMethod(guard::class, $method);
        if (PHP_VERSION_ID < 80100) {
            $reflection->setAccessible(true);
        }
        return $reflection->invoke(null);
    }

    /**
     * course/mod.php: deleting or adding in a locked section is refused, elsewhere it is not.
     */
    public function test_check_mod(): void {
        $_GET = ['delete' => (string)$this->lockedforum->cmid];
        $this->assertEquals($this->lockedsection->id, $this->run_check('check_mod')->id);

        $_GET = ['delete' => (string)$this->freeforum->cmid];
        $this->assertNull($this->run_check('check_mod'));

        $_GET = ['add' => 'forum', 'id' => (string)$this->course->id, 'section' => '1'];
        $this->assertEquals($this->lockedsection->id, $this->run_check('check_mod')->id);

        $_POST = ['add' => 'forum', 'id' => (string)$this->course->id, 'section' => '2'];
        $_GET = [];
        $this->assertNull($this->run_check('check_mod'));
    }

    /**
     * course/modedit.php: updating an activity of a locked section is refused.
     */
    public function test_check_modedit(): void {
        $_POST = ['update' => (string)$this->lockedforum->cmid];
        $this->assertEquals($this->lockedsection->id, $this->run_check('check_modedit')->id);

        $_POST = ['update' => (string)$this->freeforum->cmid];
        $this->assertNull($this->run_check('check_modedit'));
    }

    /**
     * course/format/update.php: the ids array is read and checked.
     */
    public function test_check_format_update(): void {
        $_POST = ['action' => 'cm_delete', 'ids' => [(string)$this->freeforum->cmid, (string)$this->lockedforum->cmid]];
        $this->assertEquals($this->lockedsection->id, $this->run_check('check_format_update')->id);

        $_POST = ['action' => 'cm_delete', 'ids' => [(string)$this->freeforum->cmid]];
        $this->assertNull($this->run_check('check_format_update'));

        $_POST = ['action' => 'section_hide', 'id' => (string)$this->lockedsection->id];
        $this->assertEquals($this->lockedsection->id, $this->run_check('check_format_update')->id);
    }

    /**
     * course/rest.php: moving an activity into a locked section is refused.
     */
    public function test_check_rest(): void {
        $_POST = [
            'courseId' => (string)$this->course->id,
            'class' => 'resource',
            'id' => (string)$this->freeforum->cmid,
            'sectionId' => '1',
        ];
        $this->assertEquals($this->lockedsection->id, $this->run_check('check_rest')->id);

        $_POST['sectionId'] = '3';
        $this->assertNull($this->run_check('check_rest'));
    }
}
