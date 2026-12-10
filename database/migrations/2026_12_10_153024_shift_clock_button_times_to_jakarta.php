<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Until the app moved to Asia/Jakarta, the clock in and clock out buttons
 * stored now() in UTC, seven hours behind the wall clock every other entry is
 * stored in. This moves those stamps, and the attendance rows' own created and
 * updated stamps, forward to Jakarta time.
 *
 * A clock button stamp is recognised by matching the row's own created or
 * updated stamp, since both came from the same now(). A day picked from the
 * calendar carries the time the user typed instead, so it never matches.
 *
 * Rows written after the timezone change are already in Jakarta time and look
 * exactly the same, so only stamps from before the deploy are moved.
 */
return new class extends Migration
{
    /**
     * When the Asia/Jakarta release reached this server, in UTC, as the deploy
     * script printed it ("Deployed ... on YYYY-MM-DD HH:MM UTC").
     */
    private const DEPLOYED_AT_UTC = '';

    private const HOURS_AHEAD_OF_UTC = 7;

    /**
     * Two stamps from one request can straddle a second boundary.
     */
    private const SAME_REQUEST_SECONDS = 2;

    public function up(): void
    {
        /** A fresh database has nothing written in UTC. */
        if (! DB::table('attendances')->exists()) {
            return;
        }

        if (self::DEPLOYED_AT_UTC === '') {
            throw new RuntimeException('Set DEPLOYED_AT_UTC to the time the Asia/Jakarta release was deployed before running this migration.');
        }

        $this->shift(self::DEPLOYED_AT_UTC);
    }

    /**
     * The stamps cannot be told apart from the corrected ones afterwards, so
     * this is not undone. Restore a backup instead.
     */
    public function down(): void
    {
        //
    }

    /**
     * Move every attendance stamp written in UTC before the given moment.
     */
    public function shift(string $deployedAtUtc): void
    {
        $cutoff = Carbon::parse($deployedAtUtc)->format('Y-m-d H:i:s');

        DB::transaction(function () use ($cutoff): void {
            DB::table('attendances')
                ->where('created_at', '<', $cutoff)
                ->orderBy('id')
                ->chunkById(500, function ($rows) use ($cutoff): void {
                    foreach ($rows as $row) {
                        $updatedBeforeCutoff = $row->updated_at !== null && $row->updated_at < $cutoff;

                        $changes = ['created_at' => $this->toJakarta($row->created_at)];

                        if ($this->sameMoment($row->clocked_in_at, $row->created_at)) {
                            $changes['clocked_in_at'] = $this->toJakarta($row->clocked_in_at);
                        }

                        if ($updatedBeforeCutoff) {
                            $changes['updated_at'] = $this->toJakarta($row->updated_at);

                            if ($this->sameMoment($row->clocked_out_at, $row->updated_at)) {
                                $changes['clocked_out_at'] = $this->toJakarta($row->clocked_out_at);
                            }
                        }

                        DB::table('attendances')->where('id', $row->id)->update($changes);
                    }
                });
        });
    }

    private function sameMoment(?string $stamp, ?string $other): bool
    {
        if ($stamp === null || $other === null) {
            return false;
        }

        return Carbon::parse($stamp)->diffInSeconds(Carbon::parse($other), true) <= self::SAME_REQUEST_SECONDS;
    }

    private function toJakarta(string $stamp): string
    {
        return Carbon::parse($stamp)->addHours(self::HOURS_AHEAD_OF_UTC)->format('Y-m-d H:i:s');
    }
};
