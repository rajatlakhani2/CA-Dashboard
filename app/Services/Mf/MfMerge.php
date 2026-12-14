<?php

namespace App\Services\Mf;

use App\Models\MfClawback;
use App\Models\MfClient;
use App\Models\MfClientMerge;
use App\Models\MfTrailLine;
use App\Services\Lic\LicImporter;
use Illuminate\Support\Facades\DB;

/** Merge two MF client records that are the same person; logged so it can be undone. */
class MfMerge
{
    public const DETAILS = ['family', 'mobile', 'email', 'pan', 'lic_policyholder_id', 'notes'];

    public static function merge(MfClient $keep, MfClient $other, ?int $userId): MfClientMerge
    {
        abort_if($keep->id === $other->id, 422, 'Pick a different client.');

        return DB::transaction(function () use ($keep, $other, $userId) {
            $filled = [];
            foreach (self::DETAILS as $f) {
                if (blank($keep->{$f}) && filled($other->{$f})) {
                    $keep->{$f} = $other->{$f};
                    $filled[] = $f;
                }
            }
            $log = MfClientMerge::create(['kept_client_id' => $keep->id, 'merged_name' => $other->name, 'merged_by' => $userId,
                'merged_client' => $other->only(array_merge(['name', 'other_names'], self::DETAILS)) + ['filled' => $filled]]);
            MfTrailLine::query()->where('mf_client_id', $other->id)->update(['mf_client_id' => $keep->id]);
            MfClawback::query()->where('mf_client_id', $other->id)->update(['mf_client_id' => $keep->id]);
            $keep->other_names = collect($keep->other_names ?? [])->merge([$other->name])->merge($other->other_names ?? [])
                ->map(fn ($n) => trim((string) $n))->filter()->unique()->reject(fn ($n) => $n === $keep->name)->values()->all();
            $keep->save();
            $other->delete();

            return $log;
        });
    }

    public static function undo(MfClientMerge $log, ?int $userId): MfClient
    {
        abort_if($log->undone_at !== null, 422, 'This merge was already undone.');

        return DB::transaction(function () use ($log, $userId) {
            $snap = $log->merged_client;
            $restored = MfClient::create(collect($snap)->only(array_merge(['name'], self::DETAILS))->all());
            $restored->other_names = $snap['other_names'] ?? null;
            $restored->save();
            $names = collect([$snap['name']])->merge($snap['other_names'] ?? []);
            $keys = $names->map(fn ($n) => LicImporter::nameKey($n))->all();
            foreach ([MfTrailLine::class, MfClawback::class] as $model) {
                $model::query()->where('mf_client_id', $log->kept_client_id)->select('client_name')->distinct()->pluck('client_name')
                    ->filter(fn ($n) => in_array(LicImporter::nameKey($n), $keys, true))
                    ->each(fn ($n) => $model::query()->where('mf_client_id', $log->kept_client_id)->where('client_name', $n)->update(['mf_client_id' => $restored->id]));
            }
            if ($keep = $log->kept) {
                foreach ($snap['filled'] ?? [] as $f) {
                    if ((string) $keep->{$f} === (string) ($snap[$f] ?? '')) {
                        $keep->{$f} = null;
                    }
                }
                $keep->other_names = collect($keep->other_names ?? [])->reject(fn ($n) => $names->contains($n))->values()->all() ?: null;
                $keep->save();
            }
            $log->update(['undone_at' => now(), 'undone_by' => $userId]);

            return $restored;
        });
    }
}
