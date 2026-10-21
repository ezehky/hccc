<?php

namespace App\Services;

use App\Enums\StatusDefault;
use App\Models\Zone;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Collection;

/**
 * Parish zones as a list somebody can keep in a spreadsheet.
 *
 * The admin screen and an imported file write a zone the same way, so the rules
 * and the slug live here rather than on the page.
 */
#[Singleton]
class ZoneService
{
    /**
     * @return array<string, array<int, string>>
     */
    public function formRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'status' => ['boolean'],
        ];
    }

    /**
     * A zone's slug, made once: renaming a zone keeps the slug it was given.
     */
    public function slugFor(Zone $zone): string
    {
        return $zone->slug ?: kSlug($zone->name).'-'.substr(md5(uniqid()), 0, 4);
    }

    /**
     * The export's columns. The member count is for reading and is ignored when
     * the file comes back in.
     *
     * @return array<string, string>
     */
    public function spreadsheetHeaders(): array
    {
        return [
            'name' => 'Name',
            'description' => 'Description',
            'status' => 'Status',
            'members' => 'Members',
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function spreadsheetRows(): Collection
    {
        return Zone::query()->withCount('members')->inFlowOrder()->get()
            ->map(fn (Zone $zone) => [
                'name' => $zone->name,
                'description' => $zone->description,
                'status' => $zone->status->label(),
                'members' => $zone->members_count,
            ]);
    }

    /**
     * One imported row, matched by name ignoring case. An existing zone takes the
     * cells the file filled in and keeps the rest; a new name becomes a new zone.
     * Answers whether anything changed.
     *
     * @param  array<string, mixed>  $row
     */
    public function importRow(array $row): bool
    {
        $name = trim((string) ($row['name'] ?? ''));

        if ($name === '') {
            throw new \RuntimeException('The name is blank.');
        }

        $status = StatusDefault::fromCell($row['status'] ?? null);
        if (filled($row['status'] ?? null) && ! $status) {
            throw new \RuntimeException('The status must be Active or Inactive.');
        }

        $zone = Zone::query()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first()
            ?? new Zone(['name' => $name, 'status' => StatusDefault::ACTIVE]);

        if (filled($row['description'] ?? null)) {
            $zone->description = trim((string) $row['description']);
        }

        if ($status) {
            $zone->status = $status;
        }

        validator([
            'name' => $zone->name,
            'description' => $zone->description,
            'status' => $zone->status?->isActive(),
        ], $this->formRules())->validate();

        if ($zone->exists && $zone->isClean()) {
            return false;
        }

        $zone->slug = $this->slugFor($zone);
        $zone->save();

        return true;
    }
}
