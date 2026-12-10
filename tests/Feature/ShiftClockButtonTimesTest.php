<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The release that moved the app to Asia/Jakarta, in UTC.
 */
const DEPLOYED_AT = '2026-12-10 08:00:00';

beforeEach(function () {
    $this->user = User::factory()->create();
});

/**
 * Write an attendance row exactly as the database holds it.
 *
 * @param  array{clocked_in_at: string, clocked_out_at: string|null, created_at: string, updated_at: string}  $stamps
 */
function storedRow(array $stamps): int
{
    return DB::table('attendances')->insertGetId([
        'user_id' => test()->user->id,
        'status' => 'P',
        'description' => '',
        ...$stamps,
    ]);
}

/**
 * @return array{clocked_in_at: string|null, clocked_out_at: string|null, created_at: string|null, updated_at: string|null}
 */
function stampsOf(int $id): array
{
    $row = DB::table('attendances')->find($id);

    return [
        'clocked_in_at' => $row->clocked_in_at,
        'clocked_out_at' => $row->clocked_out_at,
        'created_at' => $row->created_at,
        'updated_at' => $row->updated_at,
    ];
}

function shiftClockButtonTimes(): void
{
    $migration = require database_path('migrations/2026_12_10_153024_shift_clock_button_times_to_jakarta.php');

    $migration->shift(DEPLOYED_AT);
}

test('a day clocked in and out with the buttons in UTC moves to Jakarta time', function () {
    /** Clocked in at 08:00 and out at 17:00 Jakarta time, stored in UTC. */
    $id = storedRow([
        'clocked_in_at' => '2026-12-01 01:00:00',
        'clocked_out_at' => '2026-12-01 10:00:01',
        'created_at' => '2026-12-01 01:00:00',
        'updated_at' => '2026-12-01 10:00:01',
    ]);

    shiftClockButtonTimes();

    expect(stampsOf($id))->toBe([
        'clocked_in_at' => '2026-12-01 08:00:00',
        'clocked_out_at' => '2026-12-01 17:00:01',
        'created_at' => '2026-12-01 08:00:00',
        'updated_at' => '2026-12-01 17:00:01',
    ]);
});

test('a day picked from the calendar keeps the time that was typed', function () {
    /** Typed in as 08:00 to 17:00 on the 2nd, a day later. */
    $id = storedRow([
        'clocked_in_at' => '2026-12-01 08:00:00',
        'clocked_out_at' => '2026-12-01 17:00:00',
        'created_at' => '2026-12-02 03:15:42',
        'updated_at' => '2026-12-02 03:15:42',
    ]);

    shiftClockButtonTimes();

    expect(stampsOf($id))->toBe([
        'clocked_in_at' => '2026-12-01 08:00:00',
        'clocked_out_at' => '2026-12-01 17:00:00',
        'created_at' => '2026-12-02 10:15:42',
        'updated_at' => '2026-12-02 10:15:42',
    ]);
});

test('a day still open moves only its clock in', function () {
    $id = storedRow([
        'clocked_in_at' => '2026-12-10 01:00:00',
        'clocked_out_at' => null,
        'created_at' => '2026-12-10 01:00:00',
        'updated_at' => '2026-12-10 01:00:00',
    ]);

    shiftClockButtonTimes();

    expect(stampsOf($id)['clocked_in_at'])->toBe('2026-12-10 08:00:00')
        ->and(stampsOf($id)['clocked_out_at'])->toBeNull();
});

test('a clock out after the deploy is already in Jakarta time', function () {
    /** Clocked in at 07:30 Jakarta before the deploy, out at 17:00 Jakarta after it. */
    $id = storedRow([
        'clocked_in_at' => '2026-12-10 00:30:00',
        'clocked_out_at' => '2026-12-10 17:00:00',
        'created_at' => '2026-12-10 00:30:00',
        'updated_at' => '2026-12-10 17:00:00',
    ]);

    shiftClockButtonTimes();

    expect(stampsOf($id))->toBe([
        'clocked_in_at' => '2026-12-10 07:30:00',
        'clocked_out_at' => '2026-12-10 17:00:00',
        'created_at' => '2026-12-10 07:30:00',
        'updated_at' => '2026-12-10 17:00:00',
    ]);
});

test('a day clocked after the deploy is left alone', function () {
    $stamps = [
        'clocked_in_at' => '2026-12-11 08:00:00',
        'clocked_out_at' => '2026-12-11 17:00:00',
        'created_at' => '2026-12-11 08:00:00',
        'updated_at' => '2026-12-11 17:00:00',
    ];

    $id = storedRow($stamps);

    shiftClockButtonTimes();

    expect(stampsOf($id))->toBe($stamps);
});
