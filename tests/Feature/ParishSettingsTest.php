<?php

use App\Enums\UserTypeEnum;
use App\Services\SiteConfigurationService;
use Livewire\Livewire;

test('the settings screen draws every parish key from the defaults before anything is saved', function () {
    $this->actingAs(userOfType(UserTypeEnum::ADMIN, ['email_verified_at' => now()]));

    $component = Livewire::test('pages::admin.parish.settings');

    expect($component->get('parish'))
        ->toHaveKeys(['tagline', 'mission', 'catechist_contact', 'office_services', 'livestreams', 'confession_schedule'])
        ->not->toHaveKeys(['address', 'phone', 'email', 'socials', 'hero_image', 'bank']);
});

test('saving sanitises the rich-text notes and leaves the site contact keys alone', function () {
    $this->actingAs(userOfType(UserTypeEnum::ADMIN, ['email_verified_at' => now()]));

    $service = app(SiteConfigurationService::class);
    $config = (array) ($service->getConfigs(raw: true) ?: []);
    $config['address'] = '1 Church Road';
    $service->update($config);

    Livewire::test('pages::admin.parish.settings')
        ->set('parish.mission', '<p>To love and serve.</p><script>alert(1)</script>')
        ->call('save')
        ->assertHasNoErrors();

    $stored = $service->getConfigs(raw: true);

    expect(data_get($stored, 'parish.mission'))->toContain('To love and serve.')->not->toContain('<script')
        ->and(data_get($stored, 'address'))->toBe('1 Church Road')
        ->and(data_get($stored, 'parish'))->not->toHaveKey('address');
});
