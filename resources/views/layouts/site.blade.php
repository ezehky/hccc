{{--
    The public shell: header, content, footer.

    The third layout alongside `layouts::app` (the signed-in workspaces) and
    `layouts::auth` (the sign-in screens). It exists because a public Livewire
    page had nowhere to render — `layouts::app` wants a sidebar and the
    navigation links that go with it, which a visitor has none of.

    Used as `#[Layout('layouts::site')]` on any public SFC.
--}}
<x-layouts.base class="min-h-screen" light>
    <div class="flex min-h-screen flex-col">
        <x-site.header />

        {{-- Public Livewire pages are forms. Google's translator rewrites the text
             nodes Livewire morphs, so their content is kept out of it. --}}
        <main class="notranslate flex-1" translate="no">
            {{ $slot }}
        </main>

        <x-site.footer />
    </div>
</x-layouts.base>
