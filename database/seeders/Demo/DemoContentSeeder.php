<?php

namespace Database\Seeders\Demo;

use App\Enums\UserTypeEnum;
use App\Models\Society;
use App\Models\User;
use App\Models\Zone;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * The lookups every demo seeder shares.
 *
 * The demo rows point at the seeded admin, the demo members and the seeded
 * societies and zones by their natural keys, never by id, so the seeders can
 * run in any database that has had DatabaseSeeder run on it.
 */
abstract class DemoContentSeeder extends Seeder
{
    public const DOMAIN = 'demo.test';

    protected function admin(): ?User
    {
        return User::query()->where('user_type', UserTypeEnum::ADMIN)->orderBy('id')->first();
    }

    /**
     * A demo member by the part of the address before the @.
     */
    protected function member(string $handle): ?User
    {
        return User::query()->where('email', $handle.'@'.self::DOMAIN)->first();
    }

    protected function society(string $slug): ?Society
    {
        return Society::query()->where('slug', $slug)->first();
    }

    protected function zone(int $number): ?Zone
    {
        return Zone::query()->where('slug', "zone-{$number}")->first();
    }

    /**
     * The site's own name, so no demo copy names a particular church.
     */
    protected function parishName(): string
    {
        $name = kSiteConfig('name');

        return \is_string($name) && $name !== '' ? $name : (string) config('app.name');
    }

    protected function today(): CarbonImmutable
    {
        return CarbonImmutable::today();
    }

    /**
     * The most recent Sunday, today included.
     */
    protected function lastSunday(): CarbonImmutable
    {
        $today = $this->today();

        return $today->isSunday() ? $today : $today->previous(CarbonImmutable::SUNDAY);
    }
}
