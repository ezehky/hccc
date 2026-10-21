<?php

namespace Database\Seeders;

use App\Enums\UserTypeEnum;
use App\Models\User;
use App\Services\MemberService;
use App\Services\RoleService;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * Idempotent on purpose: seeding a database that already has these accounts
     * must not duplicate them or reset a password somebody changed.
     *
     * The admin is put on the protected role rather than on a starter one — the
     * starters ship closed, and an install whose only admin reaches nothing has
     * no screen left to fix itself from.
     */
    public function run(): void
    {
        $adminRole = app(RoleService::class)->protectedRole();

        $data = [
            [
                'name' => 'Admin User',
                'email' => 'admin@example.test',
                'password' => 'password',
                'email_verified_at' => now(),
                'ip_address' => '127.0.0.1',
                'user_type' => UserTypeEnum::ADMIN,
            ],
        ];

        foreach ($data as $userData) {
            $user = User::firstOrCreate(
                ['email' => $userData['email']],
                $userData
            );

            // Given here rather than left to the model's saving hook, because
            // DatabaseSeeder runs without model events.
            if (blank($user->member_number)) {
                $user->member_number = app(MemberService::class)->nextMemberNumber();
                $user->save();
            }

            // Attached rather than synced: seeding an install that has been running
            // for a while must not strip roles somebody added to this account.
            $user->roles()->syncWithoutDetaching([$adminRole->id]);
        }
    }
}
