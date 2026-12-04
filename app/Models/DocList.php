<?php

namespace App\Models;

use App\Support\DocListCatalog;
use Illuminate\Database\Eloquent\Model;

/** A standard list or note in Checklists & notes (e.g. "DSC – Individual"). */
class DocList extends Model
{
    use \App\Models\Concerns\BelongsToOrganization;

    protected $fillable = ['title', 'category', 'items', 'notes', 'seed_key', 'created_by'];

    protected $casts = ['items' => 'array'];

    public function tracked()
    {
        return $this->hasMany(ClientDocList::class);
    }

    /** First visit: give the firm the starter lists once. */
    public static function seedDefaultsIfEmpty(): void
    {
        if (static::query()->exists()) {
            return;
        }
        foreach (DocListCatalog::defaults() as $key => [$title, $cat, $items, $notes]) {
            static::create(['title' => $title, 'category' => $cat, 'seed_key' => $key, 'notes' => $notes,
                'items' => array_map(fn ($i) => ['en' => $i[0], 'gu' => $i[1]], $items)]);
        }
    }

    /** WhatsApp text listing the items (optionally only some indexes). */
    public static function message(string $title, array $items, ?Client $client, string $lang, ?array $only = null, bool $reminder = false): string
    {
        $firm = \App\Support\AutomationSettings::firmName();
        $name = $client?->primary_contact_name ?: ($client?->name ?? '');
        $lines = [];
        $n = 1;
        foreach ($items as $i => $item) {
            if ($only !== null && ! in_array($i, $only, true)) {
                continue;
            }
            $lines[] = $n++.'. '.($lang === 'gu' ? ($item['gu'] ?? '') ?: $item['en'] : $item['en']);
        }
        $list = implode("\n", $lines);
        if ($lang === 'gu') {
            return ($name ? "નમસ્તે {$name},\n\n" : "નમસ્તે,\n\n")
                .($reminder ? "*{$title}* માટે હજુ નીચેના દસ્તાવેજ બાકી છે:" : "*{$title}* માટે કૃપા કરીને નીચેના દસ્તાવેજ મોકલશો:")
                ."\n\n{$list}\n\nઆભાર,\n{$firm}";
        }

        return ($name ? "Dear {$name},\n\n" : "Hello,\n\n")
            .($reminder ? "For *{$title}*, these documents are still pending:" : "For *{$title}*, kindly share the following documents:")
            ."\n\n{$list}\n\nThank you,\n{$firm}";
    }
}
