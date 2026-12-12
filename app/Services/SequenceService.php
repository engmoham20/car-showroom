<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class SequenceService
{
    /** يولّد رقماً متسلسلاً فريداً بقفل على الصف لمنع التكرار عند التزامن. */
    public function next(string $key, string $prefix, int $pad = 6): string
    {
        return DB::transaction(function () use ($key, $prefix, $pad) {
            DB::table('document_sequences')->insertOrIgnore(['sequence_key' => $key, 'last_number' => 0]);

            $row = DB::table('document_sequences')
                ->where('sequence_key', $key)
                ->lockForUpdate()
                ->first();

            $next = ((int) $row->last_number) + 1;

            DB::table('document_sequences')->where('sequence_key', $key)->update(['last_number' => $next]);

            return $prefix.str_pad((string) $next, $pad, '0', STR_PAD_LEFT);
        });
    }
}
