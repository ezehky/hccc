<?php

use App\Enums\ClergyGroupEnum;
use App\Models\HistoryMilestone;
use App\Services\ParishContentService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('layouts::site')] class extends Component
{
    public function mount(): void
    {
        kSetSiteTitle('about');
    }

    #[Computed]
    public function milestones(): Collection
    {
        return HistoryMilestone::query()->active()->chronological()->limit(4)->get();
    }

    #[Computed]
    public function clergy(): Collection
    {
        return app(ParishContentService::class)->clergy(ClergyGroupEnum::CURRENT);
    }

    #[Computed]
    public function albums(): Collection
    {
        return app(ParishContentService::class)->albums()->limit(3)->get();
    }
};
?>

<div>
    <x-parish.page-intro :eyebrow="__('About')" :title="__('About Holy Cross')">
        {{ data_get($_configs, 'parish.about_intro') ?: __('Holy Cross Catholic Church is a parish community in Gwarinpa, Abuja.') }}
        <x-slot:actions>
            <flux:button :href="route('about.history')" variant="primary" icon="clock">{{ __('Explore parish history') }}</flux:button>
        </x-slot:actions>
    </x-parish.page-intro>

    <div class="space-y-14 py-12">
        @if (kSiteConfig('parish.mission'))
            <x-parish.section :title="__('Our mission')">
                {{-- Sanitised rich text: Parish settings runs it through BlogService::sanitize(). --}}
                <div class="rich-prose max-w-3xl text-[15px] leading-relaxed text-slate-700 dark:text-slate-300">{!! kSiteConfig('parish.mission') !!}</div>
            </x-parish.section>
        @endif

        <x-parish.section :title="__('Our story')" :link="route('about.history')" :link-label="__('Full history')">
            @if ($this->milestones->isEmpty())
                <x-parish.empty icon="clock" :title="__('The parish history is being compiled')">{{ __('Verified milestones will appear here once the parish has approved them.') }}</x-parish.empty>
            @else
                <ol class="grid gap-4 md:grid-cols-4">
                    @foreach ($this->milestones as $milestone)
                        <li class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-white/10 dark:bg-slate-900">
                            <p class="font-heading text-2xl font-bold text-lime-700 dark:text-lime-300">{{ $milestone->dateLabel() }}</p>
                            <p class="mt-1 font-medium text-ink dark:text-white">{{ $milestone->title }}</p>
                        </li>
                    @endforeach
                </ol>
            @endif
        </x-parish.section>

        <x-parish.section :title="__('Clergy & leadership')" :link="route('about.clergy')" :link-label="__('Meet our clergy')">
            @if ($this->clergy->isEmpty())
                <x-parish.empty icon="user" :title="__('Clergy profiles have not been published yet')" />
            @else
                <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach ($this->clergy as $person)
                        <div class="rounded-2xl border border-slate-200 bg-white p-5 text-center dark:border-white/10 dark:bg-slate-900">
                            <img src="{{ $person->photoUrl() ?? $person->imageUrl() }}" alt="{{ $person->personName() }}" class="mx-auto h-20 w-20 rounded-full object-cover">
                            <p class="mt-3 font-heading font-bold text-ink dark:text-white">{{ $person->displayName() }}</p>
                            <p class="text-sm text-slate-500">{{ $person->position }}</p>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-parish.section>

        @if ($this->albums->isNotEmpty())
            <x-parish.section :title="__('Parish life in pictures')" :link="route('gallery')" :link-label="__('Gallery')">
                <div class="grid gap-5 md:grid-cols-3">
                    @foreach ($this->albums as $album)
                        <x-parish.card :href="route('gallery.show', $album)" :title="$album->name" />
                    @endforeach
                </div>
            </x-parish.section>
        @endif
    </div>
</div>
