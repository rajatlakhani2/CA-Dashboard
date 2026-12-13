<?php

namespace App\Services\Lic;

use App\Models\LicHolderMerge;
use App\Models\LicPolicy;
use App\Models\LicPolicyholder;
use Illuminate\Support\Facades\DB;

/** Merge two policyholder records that are the same person; logged so it can be undone. */
class LicMerge
{
    public const DETAILS = ['mobile', 'email', 'dob', 'address', 'city', 'pan', 'greet_as', 'notes'];

    public static function merge(LicPolicyholder $keep, LicPolicyholder $other, ?int $userId): LicHolderMerge
    {
        abort_if($keep->id === $other->id, 422, 'Pick a different policyholder.');

        return DB::transaction(function () use ($keep, $other, $userId) {
            $policyIds = LicPolicy::query()->where('lic_policyholder_id', $other->id)->pluck('id')->all();
            $log = LicHolderMerge::create([
                'kept_holder_id' => $keep->id, 'merged_name' => $other->name,
                'merged_holder' => $other->only(array_merge(['name', 'other_names', 'language', 'reminders_enabled'], self::DETAILS))
                    + ['filled' => []],
                'policy_ids' => $policyIds, 'merged_by' => $userId,
            ]);
            LicPolicy::query()->whereIn('id', $policyIds)->update(['lic_policyholder_id' => $keep->id]);

            // fill blanks on the kept record from the merged one (remember which, to clear them on undo)
            $filled = [];
            foreach (self::DETAILS as $f) {
                if (blank($keep->{$f}) && filled($other->{$f})) {
                    $keep->{$f} = $other->{$f};
                    $filled[] = $f;
                }
            }
            $names = collect($keep->other_names ?? [])->merge([$other->name])->merge($other->other_names ?? [])
                ->map(fn ($n) => trim((string) $n))->filter()->unique()->reject(fn ($n) => $n === $keep->name)->values()->all();
            $keep->other_names = $names;
            $keep->save();

            $snap = $log->merged_holder;
            $snap['filled'] = $filled;
            $log->update(['merged_holder' => $snap]);
            $other->delete();

            return $log;
        });
    }

    public static function undo(LicHolderMerge $log, ?int $userId): LicPolicyholder
    {
        abort_if($log->undone_at !== null, 422, 'This merge was already undone.');

        return DB::transaction(function () use ($log, $userId) {
            $snap = $log->merged_holder;
            $restored = LicPolicyholder::create(collect($snap)->only(array_merge(['name', 'language', 'reminders_enabled'], self::DETAILS))->all());
            $restored->other_names = $snap['other_names'] ?? null;
            $restored->save();
            LicPolicy::query()->whereIn('id', $log->policy_ids ?? [])->where('lic_policyholder_id', $log->kept_holder_id)
                ->update(['lic_policyholder_id' => $restored->id]);

            if ($keep = $log->kept) {
                foreach ($snap['filled'] ?? [] as $f) {
                    if ((string) $keep->{$f} === (string) ($snap[$f] ?? '')) {
                        $keep->{$f} = null;
                    }
                }
                $drop = collect([$snap['name']])->merge($snap['other_names'] ?? []);
                $keep->other_names = collect($keep->other_names ?? [])->reject(fn ($n) => $drop->contains($n))->values()->all() ?: null;
                $keep->save();
            }
            $log->update(['undone_at' => now(), 'undone_by' => $userId]);

            return $restored;
        });
    }
}
