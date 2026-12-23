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

namespace local_examheartbeat\local;

use local_examheartbeat\external\upload_screenshot;

/**
 * Tests for the limits on what a learner's browser may store.
 *
 * @package    local_examheartbeat
 * @category   test
 * @author     Fliega (https://github.com/Fliega)
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_examheartbeat\local\screenshots
 * @covers \local_examheartbeat\local\sessions
 * @covers \local_examheartbeat\external\upload_screenshot
 */
final class screenshots_test extends \advanced_testcase {
    /** @var \stdClass The learner's session. */
    private \stdClass $session;

    /** @var string A small image as base64. */
    private string $image;

    /**
     * Creates a learner with a running attempt.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_examheartbeat');
        $this->session = $generator->create_session($generator->create_exam());
        $this->image = base64_encode("\xFF\xD8\xFF" . str_repeat('x', 200));
    }

    /**
     * Stores a screenshot and returns the reason it was filed under, or the error code.
     *
     * @param string $reason Reason the browser gives.
     * @param int $now Time.
     * @return string
     */
    private function store(string $reason, int $now): string {
        global $DB;
        try {
            $id = screenshots::store($this->session, $this->image, $reason, 100, 100, $now);
            return $DB->get_field('local_examheartbeat_shot', 'reason', ['id' => $id]);
        } catch (\moodle_exception $exception) {
            return $exception->errorcode;
        }
    }

    /**
     * A screenshot counts as requested once per request of a proctor. Without one the usual interval applies.
     */
    public function test_requested(): void {
        $now = time();
        $this->assertSame('periodic', $this->store('requested', $now));
        $this->assertSame('screenshottoofast', $this->store('requested', $now + 1));
        $this->assertSame('screenshottoofast', $this->store('manual', $now + 3));

        commands::request_snapshot((int) $this->session->quizid, [(int) $this->session->userid], 2, $now + 1);
        $this->assertSame('screenshottoofast', $this->store('requested', $now + 1));
        $this->assertCount(1, commands::pull($this->session, $now + 2, ['snapshot']));
        $this->assertSame('requested', $this->store('requested', $now + 2));
        $this->assertSame('screenshottoofast', $this->store('requested', $now + 2));
        $this->assertSame('periodic', $this->store('periodic', $now + 60));
    }

    /**
     * One attempt cannot fill the file store.
     */
    public function test_largest_number(): void {
        global $DB;
        $now = time();
        $row = [
            'quizid' => $this->session->quizid,
            'cmid' => $this->session->cmid,
            'sessionid' => $this->session->id,
            'userid' => $this->session->userid,
            'timecreated' => $now - HOURSECS,
        ];
        $DB->insert_records('local_examheartbeat_shot', array_fill(0, screenshots::MAXPERATTEMPT, $row));
        $this->assertSame('screenshotlimit', $this->store('periodic', $now));
    }

    /**
     * Nothing is stored when monitoring is switched off for the quiz.
     */
    public function test_monitoring_off(): void {
        global $DB;
        $row = config_manager::row((int) $this->session->quizid);
        $settings = ['enabled' => 0, 'screenmode' => 1, 'screenshots' => 1];
        $DB->set_field('local_examheartbeat_config', 'config', json_encode($settings), ['id' => $row->id]);
        config_manager::reset();
        $this->setUser($this->session->userid);
        try {
            upload_screenshot::execute((int) $this->session->attemptid, $this->image, 'periodic', 100, 100);
            $this->fail('The screenshot was accepted.');
        } catch (\moodle_exception $exception) {
            $this->assertSame('screenoff', $exception->errorcode);
        }
        $this->assertSame(0, $DB->count_records('local_examheartbeat_shot', ['sessionid' => $this->session->id]));
    }

    /**
     * A full timeline takes no more events from the browser, but the counters go on.
     */
    public function test_full_timeline(): void {
        global $DB;
        $reported = [['type' => 'tabhidden', 'detail' => '', 'offset' => 0]];
        $session = sessions::apply_beat($this->session, [], $reported, 'browser', time());
        $this->assertSame(1, $DB->count_records('local_examheartbeat_event', ['type' => 'tabhidden']));

        $row = [
            'quizid' => $session->quizid,
            'sessionid' => $session->id,
            'userid' => $session->userid,
            'type' => 'focus',
            'severity' => 0,
            'detail' => '',
            'ip' => '',
            'timecreated' => time(),
        ];
        $DB->insert_records('local_examheartbeat_event', array_fill(0, sessions::MAXEVENTS, $row));
        $session = sessions::apply_beat($session, [], $reported, 'browser', time());
        $this->assertSame(1, $DB->count_records('local_examheartbeat_event', ['type' => 'tabhidden']));
        $this->assertEquals(2, $session->tabswitches);
    }
}
