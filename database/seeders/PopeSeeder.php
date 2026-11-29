<?php

namespace Database\Seeders;

use App\Enums\ClergyGroupEnum;
use App\Enums\ClergyRankEnum;
use App\Enums\MediaVisibilityEnum;
use App\Enums\StatusDefault;
use App\Enums\UserTypeEnum;
use App\Models\Clergy;
use App\Models\Image;
use App\Models\ImageFolder;
use App\Models\ImageUsage;
use App\Models\User;
use App\Services\CloudStorageService;
use App\Services\ImageLibraryService;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Throwable;

class PopeSeeder extends Seeder
{
    protected const FOLDER = 'Popes';

    protected ?ImageFolder $folder = null;

    /**
     * Run the database seeds.
     *
     * Every pope from Peter to the present, names, years, birth names and
     * birthplaces as the Holy See's own list gives them (vatican.va, "Supreme
     * Pontiffs") - including its "or" where a year is disputed. Kept in
     * database/data/popes.json so seeding needs no network. Seeded published:
     * these are the Church's facts, not the parish's.
     *
     * The portraits in database/data/popes/ are the lead images of the popes'
     * Wikipedia articles, kept only where Wikimedia Commons marks the file as
     * free to reuse; credits.json beside them records each source, licence and
     * author. They go into the image library, in a shared "Popes" folder, the
     * way an administrator would have uploaded them.
     *
     * Safe to run again. A missing pope is added; an existing one only has an
     * empty bio or photograph filled, so an administrator's edits survive - and
     * a seeded portrait whose file or URL went stale is put right. A
     * name the list repeats (Benedict IX reigned three times) is matched by
     * occurrence, the first Benedict IX to the oldest such row, and so on.
     * When a new pope is elected, add him to the end of the file, mark his
     * predecessor past by hand, and seed again.
     */
    public function run(): void
    {
        $path = database_path('data/popes.json');
        $popes = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        if (! \is_array($popes)) {
            $this->command?->warn('database/data/popes.json is missing or unreadable — skipping popes.');

            return;
        }

        $existing = Clergy::query()
            ->where('clergy_rank', ClergyRankEnum::POPE)
            ->orderBy('id')
            ->get()
            ->groupBy('full_name');

        $uploader = User::query()->where('user_type', UserTypeEnum::ADMIN)->orderBy('id')->first();
        $seen = [];
        $last = \count($popes) - 1;

        foreach ($popes as $index => $pope) {
            $name = $pope['name'];
            $occurrence = $seen[$name] = ($seen[$name] ?? 0) + 1;

            $clergy = $existing->get($name)?->get($occurrence - 1) ?? Clergy::query()->create([
                'full_name' => $name,
                'title' => 'Pope',
                'position' => 'Supreme Pontiff',
                'clergy_rank' => ClergyRankEnum::POPE,
                'clergy_group' => $index === $last ? ClergyGroupEnum::CURRENT : ClergyGroupEnum::PAST,
                'tenure_start' => $pope['start'],
                'tenure_end' => $pope['end'],
                // Newest first: the current pope is 1, Peter is last.
                'flow_order' => \count($popes) - $index,
                'status' => StatusDefault::ACTIVE,
            ]);

            if (blank($clergy->bio) && filled($pope['bio'] ?? null)) {
                $clergy->bio = $pope['bio'];
            }

            $image = $uploader && (blank($clergy->image) || $this->isSeededPortrait($clergy, $name))
                ? $this->portrait($index + 1, $name, $uploader)
                : null;

            if ($image && $clergy->image !== $image->url()) {
                $clergy->image = $image->url();
                app(ImageLibraryService::class)->attach($image, $clergy);
            }

            if ($clergy->isDirty()) {
                $clergy->save();
            }
        }
    }

    /**
     * The library image for this pope, uploaded the first time it is needed.
     * Found again by its title, so a re-run - or Benedict IX's second and third
     * reigns - reuses the one already there.
     *
     * One whose file is gone is uploaded again from the bundled portrait. That
     * happens when it was seeded onto this server before R2 was on and a deploy
     * wiped the disk: the sync cannot move a file that is on neither disk, so it
     * skips it for good. Anything using the old row is moved to the new one.
     */
    protected function portrait(int $number, string $name, User $uploader): ?Image
    {
        $file = collect(glob(database_path(\sprintf('data/popes/%03d.*', $number))) ?: [])->first();

        if (! $file) {
            return null;
        }

        $folder = $this->folder($uploader);
        $title = 'Pope '.$name;
        $existing = Image::query()->where('image_folder_id', $folder->id)->where('title', $title)->first();

        if ($existing && $this->fileExists($existing)) {
            return $existing;
        }

        $image = app(ImageLibraryService::class)->store(
            $uploader,
            new UploadedFile($file, basename($file), mime_content_type($file) ?: null, null, true),
            $title,
            $folder,
            MediaVisibilityEnum::PUBLIC,
        );

        if ($existing && $image) {
            ImageUsage::query()->where('image_id', $existing->id)->update(['image_id' => $image->id]);
            $existing->delete();
        }

        return $image;
    }

    protected function fileExists(Image $image): bool
    {
        try {
            return Storage::disk($image->disk ?: CloudStorageService::LOCAL_DISK)->exists($image->file_path);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Whether the photograph saved on this pope is the seeded portrait - at any
     * address, on any disk - rather than one somebody picked by hand. The library
     * names a stored file after its title, and the portrait's title is the pope's.
     */
    protected function isSeededPortrait(Clergy $clergy, string $name): bool
    {
        return str_starts_with(basename((string) parse_url((string) $clergy->image, PHP_URL_PATH)), kSlug('Pope '.$name).'_');
    }

    protected function folder(User $uploader): ImageFolder
    {
        return $this->folder ??= ImageFolder::query()->whereNull('user_id')->whereNull('parent_id')->where('name', self::FOLDER)->first()
            ?? app(ImageLibraryService::class)->createFolder($uploader, self::FOLDER, shared: true);
    }
}
