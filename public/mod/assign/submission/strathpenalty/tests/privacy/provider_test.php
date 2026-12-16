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

namespace assignsubmission_strathpenalty\privacy;

use core_privacy\local\metadata\null_provider;

/**
 * Tests for the assignsubmission_strathpenalty privacy provider.
 *
 * @package    assignsubmission_strathpenalty
 * @category   test
 * @copyright  2026 University of Strathclyde
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
final class provider_test extends \advanced_testcase {
    /**
     * The plugin stores no personal data, so it declares a null provider with a real reason string (ticket 17).
     *
     * @return void
     */
    public function test_null_provider(): void {
        $this->assertInstanceOf(null_provider::class, new provider());
        $reason = provider::get_reason();
        $this->assertTrue(get_string_manager()->string_exists($reason, 'assignsubmission_strathpenalty'));
        $this->assertNotEmpty(get_string($reason, 'assignsubmission_strathpenalty'));
    }
}
