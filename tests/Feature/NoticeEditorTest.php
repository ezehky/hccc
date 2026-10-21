<?php

use App\Enums\SocietyOfficerEnum;
use App\Enums\StatusNotice;
use App\Enums\UserTypeEnum;
use App\Models\Notice;
use App\Models\Society;
use App\Models\SocietyOfficer;
use Livewire\Livewire;

test('a parish announcement saves the body written in the editor', function () {
    $this->actingAs(userOfType(UserTypeEnum::ADMIN, ['email_verified_at' => now()]));

    Livewire::test('pages::admin.parish.notice-edit')
        ->set('title', 'Parish bazaar')
        ->set('body', '<p>Come one, come all.</p>')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.parish.notices', ['view' => 'all']));

    $notice = Notice::query()->firstWhere('title', 'Parish bazaar');

    expect($notice->body)->toContain('Come one, come all.')
        ->and($notice->status)->toBe(StatusNotice::APPROVED);
});

test('editing an announcement opens with its body already loaded', function () {
    $this->actingAs(userOfType(UserTypeEnum::ADMIN, ['email_verified_at' => now()]));

    $notice = Notice::query()->create(['title' => 'Old', 'slug' => 'old', 'body' => '<p>Original wording</p>', 'status' => StatusNotice::APPROVED]);

    Livewire::test('pages::admin.parish.notice-edit', ['notice' => $notice])
        ->assertSet('body', '<p>Original wording</p>');
});

test('a new announcement cannot be scheduled into the past', function () {
    $this->actingAs(userOfType(UserTypeEnum::ADMIN, ['email_verified_at' => now()]));

    Livewire::test('pages::admin.parish.notice-edit')
        ->set('title', 'Late')
        ->set('body', '<p>Too late</p>')
        ->set('publish_at', kParishNow()->subDay()->format('Y-m-d\TH:i'))
        ->call('save')
        ->assertHasErrors(['publish_at']);
});

test('a society notice is not editable from the parish editor', function () {
    $this->actingAs(userOfType(UserTypeEnum::ADMIN, ['email_verified_at' => now()]));

    $society = Society::query()->create(['name' => 'CWO', 'slug' => 'cwo']);
    $notice = Notice::query()->create(['society_id' => $society->id, 'title' => 'Theirs', 'slug' => 'theirs', 'body' => 'x']);

    $this->get(route('admin.parish.notices.edit', $notice))->assertNotFound();
});

test('a society officer drafts an announcement on its own page', function () {
    $officer = userOfType(UserTypeEnum::USER, ['email_verified_at' => now()]);
    $society = Society::query()->create(['name' => 'CYON', 'slug' => 'cyon']);
    SocietyOfficer::query()->create(['society_id' => $society->id, 'user_id' => $officer->id, 'officer_role' => SocietyOfficerEnum::SECRETARY, 'starts_on' => now()->toDateString()]);

    $this->actingAs($officer);

    Livewire::test('pages::user.society-notice', ['society' => $society])
        ->set('title', 'Youth rally')
        ->set('body', '<p>Saturday at ten.</p>')
        ->call('save', true)
        ->assertHasNoErrors();

    $notice = $society->notices()->firstWhere('title', 'Youth rally');

    expect($notice->body)->toContain('Saturday at ten.')
        ->and($notice->status)->toBe(StatusNotice::SUBMITTED);
});

test('an officer cannot reach another society\'s notice by id', function () {
    $officer = userOfType(UserTypeEnum::USER, ['email_verified_at' => now()]);
    $mine = Society::query()->create(['name' => 'CYON', 'slug' => 'cyon']);
    $theirs = Society::query()->create(['name' => 'CMO', 'slug' => 'cmo']);
    SocietyOfficer::query()->create(['society_id' => $mine->id, 'user_id' => $officer->id, 'officer_role' => SocietyOfficerEnum::PRESIDENT, 'starts_on' => now()->toDateString()]);

    $notice = Notice::query()->create(['society_id' => $theirs->id, 'title' => 'Theirs', 'slug' => 'theirs', 'body' => 'x']);

    $this->actingAs($officer)->get(route('user.society.notice.edit', [$mine->id, $notice->id]))->assertNotFound();
    $this->actingAs($officer)->get(route('user.society.notice.create', $theirs->id))->assertNotFound();
});
