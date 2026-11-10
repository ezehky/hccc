<?php

namespace Database\Seeders\Demo;

use App\Enums\DirectoryShareEnum;
use App\Enums\GenderEnum;
use App\Enums\SocietyOfficerEnum;
use App\Enums\StatusMembership;
use App\Enums\StatusUser;
use App\Enums\UserTypeEnum;
use App\Enums\VocationEnum;
use App\Models\SocietyMember;
use App\Models\SocietyOfficer;
use App\Models\User;
use App\Models\UserProfile;
use App\Services\MemberService;
use App\Services\ZoneService;

/**
 * Two dozen invented parishioners: men in the CMO, women in the CWO, the youth
 * in CYON, each in a zone and one or two other societies, and a handful of
 * them holding office.
 *
 * Every account signs in with "password". firstOrCreate on the email, so a
 * second run never resets a password somebody changed while trying the site.
 */
class DemoMemberSeeder extends DemoContentSeeder
{
    public function run(): void
    {
        $admin = $this->admin();

        foreach ($this->members() as $index => $member) {
            $user = User::query()->firstOrCreate(
                ['email' => $member['handle'].'@'.self::DOMAIN],
                [
                    'name' => $member['name'],
                    'password' => 'password',
                    'email_verified_at' => now(),
                    'phone_number' => '0803555'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT),
                    'phone_dial_code' => MemberService::DEFAULT_DIAL_CODE,
                    'phone_iso2' => 'ng',
                    'vocation' => VocationEnum::LAITY,
                    'zone_id' => $this->zone($member['zone'])?->id,
                    'user_type' => UserTypeEnum::USER,
                    'status' => StatusUser::ACTIVE,
                    'registered_by' => $admin?->id,
                    'ip_address' => '127.0.0.1',
                ],
            );

            if (blank($user->member_number)) {
                $user->member_number = app(MemberService::class)->nextMemberNumber();
                $user->save();
            }

            UserProfile::query()->updateOrCreate(
                ['user_id' => $user->id],
                [
                    'gender' => $member['gender'],
                    'work' => $member['work'],
                    // Half the parish in Find Me, so the directory has both a
                    // result and someone it does not find.
                    'directory_listed' => $index % 2 === 0,
                    'directory_shares' => $index % 2 === 0 ? [
                        DirectoryShareEnum::PHOTO->value,
                        DirectoryShareEnum::POSITIONS->value,
                        DirectoryShareEnum::SOCIETIES->value,
                        DirectoryShareEnum::ZONE->value,
                    ] : [],
                ],
            );

            foreach ($member['societies'] as $slug) {
                if (! $society = $this->society($slug)) {
                    continue;
                }

                SocietyMember::query()->firstOrCreate(
                    ['society_id' => $society->id, 'user_id' => $user->id],
                    [
                        'membership_status' => StatusMembership::ACTIVE,
                        'joined_on' => $this->today()->subYears(($index % 6) + 1)->startOfMonth(),
                        'added_by' => $admin?->id,
                    ],
                );
            }
        }

        foreach ($this->officers() as [$slug, $handle, $role, $ended]) {
            $society = $this->society($slug);
            $user = $this->member($handle);

            if (! $society || ! $user) {
                continue;
            }

            // A past term runs the two years before the current one, so each
            // society shows a predecessor in its officer history.
            $starts = $ended
                ? $this->today()->subYears(3)->startOfYear()
                : $this->today()->subYear()->startOfYear();

            SocietyOfficer::query()->updateOrCreate(
                ['society_id' => $society->id, 'user_id' => $user->id, 'officer_role' => $role],
                [
                    'starts_on' => $starts,
                    'ends_on' => $ended ? $this->today()->subYear()->startOfYear()->subDay() : null,
                    'can_manage_members' => \in_array($role, [SocietyOfficerEnum::PRESIDENT, SocietyOfficerEnum::SECRETARY], true),
                    'appointed_by' => $admin?->id,
                ],
            );
        }

        $this->seedZones();
    }

    /**
     * Four zones get a name and an executive drawn from the people who live
     * there. The rest stay numbers, to show both on the site.
     */
    protected function seedZones(): void
    {
        $admin = $this->admin();
        $service = app(ZoneService::class);

        $zones = [
            1 => ["St. Peter's", [['chinedu.okeke', SocietyOfficerEnum::PRESIDENT], ['ngozi.okafor', SocietyOfficerEnum::SECRETARY]]],
            2 => ["St. Paul's", [['emeka.nwosu', SocietyOfficerEnum::PRESIDENT], ['adaeze.nnamdi', SocietyOfficerEnum::SECRETARY]]],
            3 => ['Holy Family', [['oluwaseun.adeyemi', SocietyOfficerEnum::PRESIDENT], ['funmilayo.ajayi', SocietyOfficerEnum::SECRETARY]]],
            4 => ["St. Michael's", [['ifeanyi.eze', SocietyOfficerEnum::PRESIDENT], ['david.okoro', SocietyOfficerEnum::SECRETARY]]],
        ];

        foreach ($zones as $number => [$name, $officers]) {
            if (! $zone = $this->zone($number)) {
                continue;
            }

            $zone->display_name = $name;
            $zone->save();
            $society = $service->syncSociety($zone);
            $society->summary ??= "The families of {$name} zone, meeting monthly for prayer and fellowship.";
            $society->meeting_schedule ??= 'Last Sunday of the month, 4pm, at a member\'s home';
            $society->save();

            foreach ($officers as [$handle, $role]) {
                if (! $user = $this->member($handle)) {
                    continue;
                }

                SocietyOfficer::query()->updateOrCreate(
                    ['society_id' => $society->id, 'user_id' => $user->id, 'officer_role' => $role],
                    [
                        'starts_on' => $this->today()->subYear()->startOfYear(),
                        'ends_on' => null,
                        'can_manage_members' => true,
                        'appointed_by' => $admin?->id,
                    ],
                );
            }
        }
    }

    /**
     * @return array<int, array{handle: string, name: string, gender: GenderEnum, zone: int, work: string, societies: array<int, string>}>
     */
    protected function members(): array
    {
        return [
            // The men.
            ['handle' => 'chinedu.okeke', 'name' => 'Chinedu Okeke', 'gender' => GenderEnum::MALE, 'zone' => 1, 'work' => 'Civil engineer', 'societies' => ['cmo', 'ksm']],
            ['handle' => 'emeka.nwosu', 'name' => 'Emeka Nwosu', 'gender' => GenderEnum::MALE, 'zone' => 2, 'work' => 'Accountant', 'societies' => ['cmo', 'svdp']],
            ['handle' => 'oluwaseun.adeyemi', 'name' => 'Oluwaseun Adeyemi', 'gender' => GenderEnum::MALE, 'zone' => 3, 'work' => 'Secondary school teacher', 'societies' => ['cmo', 'lectors']],
            ['handle' => 'ifeanyi.eze', 'name' => 'Ifeanyi Eze', 'gender' => GenderEnum::MALE, 'zone' => 4, 'work' => 'Pharmacist', 'societies' => ['cmo', 'ksji']],
            ['handle' => 'tunde.bakare', 'name' => 'Tunde Bakare', 'gender' => GenderEnum::MALE, 'zone' => 5, 'work' => 'Retired civil servant', 'societies' => ['cmo', 'wardens']],
            ['handle' => 'samuel.okonkwo', 'name' => 'Samuel Okonkwo', 'gender' => GenderEnum::MALE, 'zone' => 6, 'work' => 'Business owner', 'societies' => ['cmo', 'ccr']],
            ['handle' => 'michael.udeh', 'name' => 'Michael Udeh', 'gender' => GenderEnum::MALE, 'zone' => 7, 'work' => 'Medical doctor', 'societies' => ['cmo', 'ksm']],
            ['handle' => 'joseph.ibe', 'name' => 'Joseph Ibe', 'gender' => GenderEnum::MALE, 'zone' => 8, 'work' => 'Lawyer', 'societies' => ['cmo', 'cfa']],

            // The women.
            ['handle' => 'ngozi.okafor', 'name' => 'Ngozi Okafor', 'gender' => GenderEnum::FEMALE, 'zone' => 1, 'work' => 'Nurse', 'societies' => ['cwo', 'legion-of-mary']],
            ['handle' => 'adaeze.nnamdi', 'name' => 'Adaeze Nnamdi', 'gender' => GenderEnum::FEMALE, 'zone' => 2, 'work' => 'Banker', 'societies' => ['cwo', 'lsm']],
            ['handle' => 'funmilayo.ajayi', 'name' => 'Funmilayo Ajayi', 'gender' => GenderEnum::FEMALE, 'zone' => 3, 'work' => 'Music teacher', 'societies' => ['cwo', 'choir']],
            ['handle' => 'chioma.obi', 'name' => 'Chioma Obi', 'gender' => GenderEnum::FEMALE, 'zone' => 9, 'work' => 'Fashion designer', 'societies' => ['cwo', 'ccr']],
            ['handle' => 'blessing.akpan', 'name' => 'Blessing Akpan', 'gender' => GenderEnum::FEMALE, 'zone' => 10, 'work' => 'Social worker', 'societies' => ['cwo', 'svdp']],
            ['handle' => 'grace.etim', 'name' => 'Grace Etim', 'gender' => GenderEnum::FEMALE, 'zone' => 11, 'work' => 'Auditor', 'societies' => ['cwo', 'holy-rosary']],
            ['handle' => 'patience.uche', 'name' => 'Patience Uche', 'gender' => GenderEnum::FEMALE, 'zone' => 12, 'work' => 'Caterer', 'societies' => ['cwo', 'cma']],
            ['handle' => 'theresa.onu', 'name' => 'Theresa Onu', 'gender' => GenderEnum::FEMALE, 'zone' => 13, 'work' => 'Retired headmistress', 'societies' => ['cwo', 'divine-mercy']],

            // The youth.
            ['handle' => 'david.okoro', 'name' => 'David Okoro', 'gender' => GenderEnum::MALE, 'zone' => 4, 'work' => 'Software developer', 'societies' => ['cyon', 'altar-servers']],
            ['handle' => 'peace.okpara', 'name' => 'Peace Okpara', 'gender' => GenderEnum::FEMALE, 'zone' => 5, 'work' => 'University student', 'societies' => ['cyon', 'choir']],
            ['handle' => 'kelechi.anyanwu', 'name' => 'Kelechi Anyanwu', 'gender' => GenderEnum::MALE, 'zone' => 6, 'work' => 'Graphic designer', 'societies' => ['cyon', 'altar-servers']],
            ['handle' => 'amaka.chukwu', 'name' => 'Amaka Chukwu', 'gender' => GenderEnum::FEMALE, 'zone' => 7, 'work' => 'Laboratory scientist', 'societies' => ['cyon', 'choir']],
            ['handle' => 'tobi.fashola', 'name' => 'Tobi Fashola', 'gender' => GenderEnum::MALE, 'zone' => 8, 'work' => 'Journalist', 'societies' => ['cyon', 'lectors']],
            ['handle' => 'esther.uzo', 'name' => 'Esther Uzo', 'gender' => GenderEnum::FEMALE, 'zone' => 9, 'work' => 'University student', 'societies' => ['cyon', 'legion-of-mary']],
            ['handle' => 'victor.ike', 'name' => 'Victor Ike', 'gender' => GenderEnum::MALE, 'zone' => 10, 'work' => 'Electrician', 'societies' => ['cyon', 'wardens']],
            ['handle' => 'maryjane.effiong', 'name' => 'Mary-Jane Effiong', 'gender' => GenderEnum::FEMALE, 'zone' => 14, 'work' => 'Photographer', 'societies' => ['cyon', 'ccr']],
        ];
    }

    /**
     * The society leaders. The last flag marks a term that has ended.
     *
     * @return array<int, array{0: string, 1: string, 2: SocietyOfficerEnum, 3: bool}>
     */
    protected function officers(): array
    {
        return [
            ['cmo', 'chinedu.okeke', SocietyOfficerEnum::PRESIDENT, false],
            ['cmo', 'oluwaseun.adeyemi', SocietyOfficerEnum::SECRETARY, false],
            ['cmo', 'emeka.nwosu', SocietyOfficerEnum::TREASURER, false],
            ['cmo', 'joseph.ibe', SocietyOfficerEnum::PRESIDENT, true],

            ['cwo', 'ngozi.okafor', SocietyOfficerEnum::PRESIDENT, false],
            ['cwo', 'funmilayo.ajayi', SocietyOfficerEnum::SECRETARY, false],
            ['cwo', 'grace.etim', SocietyOfficerEnum::FINANCIAL_SECRETARY, false],
            ['cwo', 'theresa.onu', SocietyOfficerEnum::PRESIDENT, true],

            ['cyon', 'david.okoro', SocietyOfficerEnum::PRESIDENT, false],
            ['cyon', 'peace.okpara', SocietyOfficerEnum::VICE_PRESIDENT, false],
            ['cyon', 'tobi.fashola', SocietyOfficerEnum::SECRETARY, false],
            ['cyon', 'maryjane.effiong', SocietyOfficerEnum::PRO, false],

            ['ksm', 'michael.udeh', SocietyOfficerEnum::PRESIDENT, false],
            ['legion-of-mary', 'esther.uzo', SocietyOfficerEnum::SECRETARY, false],
            ['legion-of-mary', 'ngozi.okafor', SocietyOfficerEnum::PRESIDENT, false],
            ['choir', 'funmilayo.ajayi', SocietyOfficerEnum::PRESIDENT, false],
            ['choir', 'amaka.chukwu', SocietyOfficerEnum::SECRETARY, false],
            ['svdp', 'blessing.akpan', SocietyOfficerEnum::PRESIDENT, false],
            ['ccr', 'samuel.okonkwo', SocietyOfficerEnum::PRESIDENT, false],
            ['altar-servers', 'kelechi.anyanwu', SocietyOfficerEnum::PRESIDENT, false],
        ];
    }
}
