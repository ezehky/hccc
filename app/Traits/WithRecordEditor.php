<?php

namespace App\Traits;

use App\Enums\ActivityActionEnum;
use App\Enums\GateAccessEnum;
use App\Enums\StatusDefault;
use App\Services\ActivityLogService;
use Flux\Flux;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Livewire\Attributes\On;

/**
 * The modal editor behind the parish catalog screens - clergy, history,
 * vacancies, banns, events, projects, societies, intention types and the rest.
 *
 * Each of those screens is the same nine-step save over a different model, so
 * the steps live here once: gate check, validate, fill, the "nothing changed"
 * short-circuit, affectedColumns() before save(), logActivity() after, close
 * the modal, reset, toast. A page supplies the model, its defaults and its
 * rules; anything the page needs to do differently it does in editorBeforeSave().
 *
 * The form is one array, $form, so a page never declares a property per column
 * and the trait never needs to know the columns.
 */
trait WithRecordEditor
{
    use WithGateProps;

    /** @var array<string, mixed> */
    public array $form = [];

    public ?int $editingId = null;

    public ?int $deleteId = null;

    /**
     * The model class this screen edits.
     *
     * @return class-string<Model>
     */
    abstract protected function editorModel(): string;

    /**
     * A blank form. Its keys are the columns the editor reads and writes.
     *
     * Every screen that draws the form defines it - a modal screen, or the
     * editor page of a screen with editorRoutes(). Only the list half of such a
     * screen leaves it empty, because it never fills a form.
     *
     * @return array<string, mixed>
     */
    protected function editorDefaults(): array
    {
        return [];
    }

    /**
     * Rules for the form, keyed by column - the trait prefixes them with "form.".
     * Defined wherever editorDefaults() is.
     *
     * @return array<string, mixed>
     */
    protected function editorRules(): array
    {
        return [];
    }

    /**
     * What one record is called in a toast and a log line: "clergy record".
     */
    abstract protected function editorSubject(): string;

    protected function editorModal(): string
    {
        return 'recordModal';
    }

    /**
     * Where a long form lives instead of the modal.
     *
     * Null, the default, is the modal. A screen whose form is too long for one -
     * a rich-text body, a list of days - returns its three route names, and the
     * same trait then drives two pages: the list, whose create() and edit() go to
     * the editor page, and the editor page itself, which calls loadEditor() in
     * mount() and whose save() comes back to the list.
     *
     * @return array{index: string, create: string, edit: string}|null
     */
    protected function editorRoutes(): ?array
    {
        return null;
    }

    /**
     * Fill the editor page from the record in its URL, or from the defaults for
     * a new one. Asks for the level the save will need, so an account that
     * cannot save is refused at the door rather than at the end of the form.
     */
    protected function loadEditor(string $pageGate, ?Model $record): void
    {
        $this->setPageGate($pageGate, $record ? GateAccessEnum::MODIFY : GateAccessEnum::CREATE);

        $this->resetEditor();
        $this->form = $this->editorDefaults();

        if ($record) {
            $this->editingId = $record->id;
            $this->form = [...$this->form, ...$this->editorFill($record)];
        }
    }

    protected function rules(): array
    {
        return collect($this->editorRules())
            ->mapWithKeys(fn ($rule, $key) => ["form.{$key}" => $rule])
            ->all();
    }

    protected function validationAttributes(): array
    {
        return collect($this->editorDefaults())
            ->mapWithKeys(fn ($value, $key) => ["form.{$key}" => kBreakText($key, lowercase: true)])
            ->all();
    }

    /**
     * Read a record into the form. Enums are flattened to their values, dates to
     * the strings a date input expects, so the form only ever holds scalars.
     *
     * @return array<string, mixed>
     */
    protected function editorFill(Model $record): array
    {
        $form = [];

        foreach (array_keys($this->editorDefaults()) as $key) {
            $value = $record->{$key};

            $form[$key] = match (true) {
                $value instanceof \BackedEnum => $value === StatusDefault::ACTIVE || $value === StatusDefault::INACTIVE
                    ? $value->isActive()
                    : $value->value,
                $value instanceof \DateTimeInterface => $record->getCasts()[$key] === 'datetime'
                    ? $value->setTimezone(kParishTimezone())->format('Y-m-d\TH:i')
                    : $value->format('Y-m-d'),
                default => $value,
            };
        }

        return $form;
    }

    /**
     * A hook for anything a page writes besides the plain form columns - a slug,
     * a converted datetime, an owner. Runs after the form is filled in.
     */
    protected function editorBeforeSave(Model $record, bool $creating): void {}

    /**
     * A hook for what can only be written once the record has an id - usage
     * rows for the photos and videos a page picked. Runs after save() and the
     * log line, before the editor closes.
     */
    protected function editorAfterSave(Model $record, bool $creating): void {}

    /**
     * A hook for what a record holds elsewhere - its usage rows - released just
     * before it is deleted, so the libraries stop guarding files nothing shows.
     */
    protected function editorBeforeDelete(Model $record): void {}

    public function create(): void
    {
        $this->checkGate(GateAccessEnum::CREATE);

        if ($routes = $this->editorRoutes()) {
            $this->redirectRoute($routes['create'], navigate: true);

            return;
        }

        $this->resetEditor();
        $this->form = $this->editorDefaults();

        Flux::modal($this->editorModal())->show();
    }

    public function edit(int $id): void
    {
        $this->checkGate(GateAccessEnum::MODIFY);

        $record = $this->editorModel()::query()->findOrFail($id);

        if ($routes = $this->editorRoutes()) {
            // The route key, not the id: a harvest year is addressed by its year.
            $this->redirectRoute($routes['edit'], [$record->getRouteKey()], navigate: true);

            return;
        }

        $this->resetEditor();
        $this->editingId = $record->id;
        $this->form = [...$this->editorDefaults(), ...$this->editorFill($record)];

        Flux::modal($this->editorModal())->show();
    }

    public function save(): bool
    {
        $creating = $this->editingId === null;

        $this->checkGate($creating ? GateAccessEnum::CREATE : GateAccessEnum::MODIFY);

        $this->validate();

        $class = $this->editorModel();
        $record = $creating ? new $class : $class::query()->findOrFail($this->editingId);

        foreach ($this->editorDefaults() as $key => $default) {
            $value = $this->form[$key] ?? $default;

            // A status switch arrives as a bool and is stored through the enum.
            if ($key === 'status' && \is_bool($value)) {
                $value = StatusDefault::from((int) $value);
            }

            $record->{$key} = $value === '' ? null : $value;
        }

        $this->editorBeforeSave($record, $creating);

        $this->respondPrimary(if: ! $creating && $record->isClean());

        // ||||||||
        // Log Service
        $serviceInstance = app(ActivityLogService::class);
        $affectedColumns = $creating ? null : $serviceInstance->affectedColumns($record);
        // ||||||||

        $record->save();

        $serviceInstance->logActivity(
            $creating ? ActivityActionEnum::CREATE : ActivityActionEnum::UPDATE,
            " {$this->editorSubject()}: ".($record->label() ?? $record->id),
            $affectedColumns,
            model: $record,
        );

        $this->editorAfterSave($record, $creating);

        return $this->afterEditorSave();
    }

    /**
     * Close the editor: the modal, or the page back to its list.
     */
    protected function afterEditorSave(): bool
    {
        if ($routes = $this->editorRoutes()) {
            $this->respondSuccess(ucfirst($this->editorSubject()).' saved.');
            $this->redirectRoute($routes['index'], navigate: true);

            return true;
        }

        Flux::modal($this->editorModal())->close();
        $this->resetEditor();
        $this->afterEditorChange();

        return $this->respondSuccess(ucfirst($this->editorSubject()).' saved.');
    }

    public function toggleStatus(int $id): bool
    {
        $this->checkGate(GateAccessEnum::MODIFY);

        $record = $this->editorModel()::query()->findOrFail($id);
        $record->status = $record->status->isActive() ? StatusDefault::INACTIVE : StatusDefault::ACTIVE;

        $serviceInstance = app(ActivityLogService::class);
        $affectedColumns = $serviceInstance->affectedColumns($record);

        $record->save();

        $serviceInstance->logActivity(ActivityActionEnum::UPDATE, " {$this->editorSubject()}: {$record->label()}", $affectedColumns, model: $record);

        $this->afterEditorChange();

        return $this->respondSuccess($record->status->isActive() ? 'Published.' : 'Hidden from the public site.');
    }

    public function confirmDelete(int $id): void
    {
        $this->checkGate(GateAccessEnum::FULL);

        $this->deleteId = $id;

        Flux::modal('deleteModal')->show();
    }

    public function delete(): bool
    {
        $this->checkGate(GateAccessEnum::FULL);

        $record = $this->editorModel()::query()->findOrFail($this->deleteId);
        $description = " {$this->editorSubject()}: {$record->label()}";

        try {
            $this->editorBeforeDelete($record);
            $record->delete();
        } catch (QueryException) {
            // A restricted foreign key: something still points here. Hiding it is
            // the answer, not losing the history that references it.
            $this->reset('deleteId');

            return $this->respondError('This record is still referenced elsewhere. Hide it instead of deleting it.');
        }

        app(ActivityLogService::class)->logActivity(ActivityActionEnum::DELETE, $description);

        $this->reset('deleteId');
        $this->afterEditorChange();

        return $this->respondSuccess(ucfirst($this->editorSubject()).' deleted.');
    }

    /**
     * Open the kit's image library for one form column. The column keeps the
     * library image's URL, which survives a rename in the library, so a parish
     * photo is uploaded once and reused rather than re-uploaded per module.
     */
    public function pickImage(string $key): void
    {
        $this->dispatch('open-image-picker', slot: "form.{$key}", multiple: false, max: 1, selected: []);
    }

    /**
     * The picker's answer. It speaks to every listener, so only a slot this
     * editor opened ("form.image") is acted on.
     *
     * @param  array<int, int>  $ids
     * @param  array<int, string>  $urls
     */
    #[On('imagesSelected')]
    public function editorImagePicked(array $ids, array $urls = [], ?string $slot = null): void
    {
        if (! $slot || ! str_starts_with($slot, 'form.')) {
            return;
        }

        $key = substr($slot, 5);

        if (\array_key_exists($key, $this->editorDefaults())) {
            $this->form[$key] = $urls[0] ?? null;
        }
    }

    /**
     * Drop whatever computed listing the page caches. Pages override this.
     */
    protected function afterEditorChange(): void {}

    protected function resetEditor(): void
    {
        $this->resetValidation();
        $this->reset('editingId', 'form');
    }
}
