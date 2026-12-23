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
 * Reads the parameters of the current request for the guards.
 *
 * The guards look at requests meant for core pages (course/mod.php, course/modedit.php...)
 * before those pages run, so they must never stop a request because of a parameter
 * they do not expect: they only decide whether the request touches something locked.
 * Every value is read with the core parameter API and cleaned before use.
 *
 * @package    local_sectionlock
 * @copyright  2026 Federico Maximiliano Centurion
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class request {
    /**
     * A single (non array) parameter as text, or null when it is missing or an array.
     *
     * @param string $name
     * @return string|null
     */
    public static function scalar(string $name): ?string {
        try {
            $value = optional_param($name, null, PARAM_RAW);
        } catch (\coding_exception $e) {
            // An array where a single value was expected (recent Moodle versions refuse it).
            return null;
        }
        if ($value === null || is_array($value)) {
            return null;
        }
        return (string)$value;
    }

    /**
     * An integer parameter, or the default when it is missing, empty or an array.
     *
     * @param string $name
     * @param int|null $default
     * @return int|null
     */
    public static function int(string $name, ?int $default = null): ?int {
        $value = self::scalar($name);
        if ($value === null || $value === '') {
            return $default;
        }
        return (int)clean_param($value, PARAM_INT);
    }

    /**
     * A text parameter cleaned with the given type, or '' when it is missing or an array.
     *
     * @param string $name
     * @param string $type one of the PARAM_ constants
     * @return string
     */
    public static function text(string $name, string $type): string {
        $value = self::scalar($name);
        if ($value === null) {
            return '';
        }
        return (string)clean_param($value, $type);
    }

    /**
     * Whether a parameter is present, not empty and not an array.
     *
     * @param string $name
     * @return bool
     */
    public static function has(string $name): bool {
        return !empty(self::scalar($name));
    }

    /**
     * An array of integers, skipping empty values; empty when the parameter is missing or malformed.
     *
     * @param string $name
     * @return int[]
     */
    public static function intarray(string $name): array {
        try {
            $raw = optional_param_array($name, [], PARAM_RAW);
        } catch (\Throwable $e) {
            // Nested arrays: not a request made by Moodle, let the page itself reject it.
            return [];
        }
        $values = [];
        foreach ($raw as $item) {
            if (is_scalar($item) && $item !== '') {
                $values[] = (int)clean_param($item, PARAM_INT);
            }
        }
        return $values;
    }

    /**
     * The JSON batch sent to lib/ajax/service.php, read the same way core does.
     *
     * @return array
     */
    public static function ajax_requests(): array {
        $raw = self::scalar('args') ?? '';
        if ($raw === '') {
            $raw = (string)file_get_contents('php://input');
        }
        $requests = json_decode($raw, true);
        return is_array($requests) ? $requests : [];
    }
}
