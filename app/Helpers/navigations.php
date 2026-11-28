<?php

use App\Enums\CategoryGroupEnum;
use App\Services\AccountDataExportService;
use App\Services\DirectoryService;
use App\Services\OutstationService;
use App\Services\ParishProgrammeService;
use App\Services\SocietyService;
use App\Services\ZoneService;

/**
 * Get page navigation links for a given key.
 *
 * This is the one place a sidebar entry is declared. Adding a screen means adding a
 * route and an entry here — nothing reads the route list to build a menu.
 *
 * @param  string  $key  The navigation key (e.g., "admin").
 * @param  bool  $strict  Whether to filter links based on strict access rules.
 * @param  bool  $grouped  Whether to return links grouped by "group" key.
 */
function kPageNavigationLinks(string $key = 'admin', bool $strict = true, bool $grouped = false): array
{
    // BUILD ONCE PER REQUEST: the tree resolves every route, so memoize it.
    static $construct = null;

    if ($construct === null) {
        // The offices behind My zone, My outstation and My society, asked once
        // rather than per item.
        $offices = auth()->check() ? app(SocietyService::class)->societiesFor(auth()->user()) : collect();
        $officeZone = $offices->first(fn ($society) => $society->kind() === 'zone');
        $officeOutstation = $offices->first(fn ($society) => $society->kind() === 'outstation');
        $officeSociety = $offices->first(fn ($society) => $society->kind() === 'society');
    }

    $construct ??= [
        'admin' => [
            'dashboard' => [
                'label' => 'Overview',
                'link' => route('admin.dashboard'),
                'icon' => 'home',
            ],
            // An administrator is a parishioner too. Their own bookings, pledges,
            // receipts and societies are in the member workspace, the same
            // screens every member uses. Never gated: see GateService::EXEMPT.
            'my-parish' => [
                'label' => 'My parish life',
                'link' => route('user.dashboard'),
                'icon' => 'heart',
            ],
            'config' => [
                'label' => 'Configuration',
                'children' => [
                    'site-info' => [
                        'label' => 'Site info',
                        'link' => route('admin.config.site'),
                    ],
                    'security' => [
                        'label' => 'Security',
                        'link' => route('admin.config.security'),
                    ],
                    'preferences' => [
                        'label' => 'Preferences',
                        'link' => route('admin.config.preferences'),
                    ],
                    'brand-colors' => [
                        'label' => 'Brand colours',
                        'link' => route('admin.config.brand-colors'),
                    ],
                    'email-senders' => [
                        'label' => 'Email Senders',
                        'link' => route('admin.config.email-senders'),
                    ],
                    'email-delivery' => [
                        'label' => 'Email delivery',
                        'link' => route('admin.config.email-delivery'),
                    ],
                    'file-storage' => [
                        'label' => 'File storage',
                        'link' => route('admin.config.file-storage'),
                    ],
                    'social-handles' => [
                        'label' => 'Social handles',
                        'link' => route('admin.config.social-handles'),
                    ],
                    'contact-locations' => [
                        'label' => 'Contact locations',
                        'link' => route('admin.config.contact-locations'),
                    ],
                    'json' => [
                        'label' => 'JSON Editor',
                        'link' => route('admin.config.json'),
                    ],
                    'notification-types' => [
                        'label' => 'Notification types',
                        'link' => route('admin.config.notification-types'),
                    ],
                    'currencies' => [
                        'label' => 'Currencies',
                        'link' => route('admin.config.currencies'),
                    ],
                    'parish-settings' => [
                        'label' => 'Parish settings',
                        'link' => route('admin.parish.settings'),
                    ],
                    'logs' => [
                        'label' => 'Log files',
                        'link' => route('admin.config.logs'),
                    ],
                ],
                'icon' => 'cog-6-tooth',
            ],
            'statics' => [
                'label' => 'Statics',
                'children' => [
                    'faqs' => [
                        'label' => 'FAQs',
                        'link' => route('admin.static.faqs'),
                    ],
                    'policies' => [
                        'label' => 'Policies',
                        'link' => route('admin.static.policies'),
                    ],
                ],
                'icon' => 'document-text',
            ],
            'mass' => [
                'label' => 'Mass & intentions',
                'children' => [
                    'today' => [
                        'label' => 'Today\'s intentions',
                        'link' => route('admin.mass.today'),
                    ],
                    'bookings' => [
                        'label' => 'Bookings',
                        'link' => route('admin.mass.bookings'),
                    ],
                    'schedule' => [
                        'label' => 'Mass schedule',
                        'link' => route('admin.mass.schedule'),
                    ],
                    'homilies' => [
                        'label' => 'Homilies & videos',
                        'link' => route('admin.mass.homilies'),
                    ],
                    'intention-types' => [
                        'label' => 'Intention types',
                        'link' => route('admin.mass.intention-types'),
                    ],
                    'liturgical-days' => [
                        'label' => 'Liturgical days',
                        'link' => route('admin.mass.liturgical-days'),
                    ],
                    'prayers' => [
                        'label' => 'Prayers & devotions',
                        'link' => route('admin.mass.prayers'),
                    ],
                ],
                'icon' => 'book-open',
            ],
            'finance' => [
                'label' => 'Finance',
                'children' => [
                    'ledger' => [
                        'label' => 'Parish ledger',
                        'link' => route('admin.finance.ledger'),
                    ],
                    'transfers' => [
                        'label' => 'Transfer review',
                        'link' => route('admin.finance.transfers'),
                    ],
                    'bank-accounts' => [
                        'label' => 'Bank accounts',
                        'link' => route('admin.finance.bank-accounts'),
                    ],
                    'subaccounts' => [
                        'label' => 'Split accounts',
                        'link' => route('admin.finance.subaccounts'),
                    ],
                    'pledges' => [
                        'label' => 'Pledges & appeals',
                        'link' => route('admin.finance.pledges'),
                    ],
                    'transactions' => [
                        'label' => 'All transactions',
                        'link' => route('admin.transactions'),
                    ],
                    'payments' => [
                        'label' => 'Payments',
                        'link' => route('admin.payments'),
                    ],
                ],
                'icon' => 'scale',
            ],
            'harvest' => [
                'label' => 'Harvest',
                'link' => route('admin.harvest'),
                'icon' => 'sparkles',
            ],
            'parish' => [
                'label' => 'Parish content',
                'children' => [
                    'notices' => [
                        'label' => 'Announcements',
                        'link' => route('admin.parish.notices'),
                    ],
                    'events' => [
                        'label' => 'Events',
                        'link' => route('admin.parish.events'),
                    ],
                    'projects' => [
                        'label' => 'Projects',
                        'link' => route('admin.parish.projects'),
                    ],
                    'clergy' => [
                        'label' => 'Clergy',
                        'link' => route('admin.parish.clergy'),
                    ],
                    'outstations' => [
                        'label' => 'Outstations',
                        'link' => route('admin.parish.outstations'),
                    ],
                    'programmes' => [
                        'label' => 'Parish programme',
                        'link' => route('admin.parish.programmes'),
                    ],
                    'history' => [
                        'label' => 'History',
                        'link' => route('admin.parish.history'),
                    ],
                    'sacraments' => [
                        'label' => 'Sacraments',
                        'link' => route('admin.parish.sacraments'),
                    ],
                    'banns' => [
                        'label' => 'Marriage banns',
                        'link' => route('admin.parish.banns'),
                    ],
                    'knighthood-banns' => [
                        'label' => 'Knighthood banns',
                        'link' => route('admin.parish.knighthood-banns'),
                    ],
                    'teachings' => [
                        'label' => 'Learn the faith',
                        'link' => route('admin.parish.teachings'),
                    ],
                    'vacancies' => [
                        'label' => 'Vacancies',
                        'link' => route('admin.parish.vacancies'),
                    ],
                ],
                'icon' => 'building-library',
            ],
            'societies' => [
                'label' => 'Societies & zones',
                'children' => [
                    'societies-list' => [
                        'label' => 'Societies',
                        'link' => route('admin.parish.societies'),
                    ],
                    'zones' => [
                        'label' => 'Zones',
                        'link' => route('admin.parish.zones'),
                    ],
                    'registrations' => [
                        'label' => 'Registrations',
                        'link' => route('admin.parish.registrations'),
                    ],
                ],
                'icon' => 'user-group',
            ],
            'office' => [
                'label' => 'Parish office',
                'children' => [
                    'appointments' => [
                        'label' => 'Appointments',
                        'link' => route('admin.parish.appointments'),
                    ],
                    'services' => [
                        'label' => 'Services & hours',
                        'link' => route('admin.parish.office'),
                    ],
                ],
                'icon' => 'calendar-days',
            ],
            'content' => [
                'label' => 'News & media',
                'children' => [
                    'blogs' => [
                        'label' => 'News',
                        'link' => route('admin.blog.blogs'),
                    ],
                    'media-posts' => [
                        'label' => 'Media posts',
                        'link' => route('admin.media-posts'),
                    ],
                    'announcements' => [
                        'label' => 'Site popup',
                        'link' => route('admin.announcements'),
                    ],
                    'categories' => [
                        'label' => 'Categories',
                        'link' => route('admin.categories', ['category_group' => CategoryGroupEnum::BLOG]),
                    ],
                    'tags' => [
                        'label' => 'Tags',
                        'link' => route('admin.tags'),
                    ],
                    'image-library' => [
                        'label' => 'Image library',
                        'link' => route('admin.image-library'),
                    ],
                    'video-library' => [
                        'label' => 'Video library',
                        'link' => route('admin.video-library'),
                    ],
                ],
                'icon' => 'newspaper',
            ],
            'marketing' => [
                'label' => 'Email Marketing',
                'children' => [
                    'campaigns' => [
                        'label' => 'Campaigns',
                        'link' => route('admin.marketing.campaigns'),
                    ],
                    'templates' => [
                        'label' => 'Templates',
                        'link' => route('admin.marketing.templates'),
                    ],
                    'sections' => [
                        'label' => 'Saved sections',
                        'link' => route('admin.marketing.sections'),
                    ],
                    'sent' => [
                        'label' => 'Sent',
                        'link' => route('admin.marketing.sent'),
                    ],
                    'settings' => [
                        'label' => 'Settings',
                        'link' => route('admin.marketing.settings'),
                    ],
                ],
                'icon' => 'megaphone',
            ],
            'users' => [
                'label' => 'Users',
                'children' => [
                    'admins' => [
                        'label' => 'Admins',
                        'link' => route('admin.admins'),
                    ],
                    'users-list' => [
                        'label' => 'Users List',
                        'link' => route('admin.users'),
                    ],
                    'roles' => [
                        'label' => 'Roles',
                        'link' => route('admin.roles'),
                    ],
                    'activity-logs' => [
                        'label' => 'Activity logs',
                        'link' => route('admin.activity-logs'),
                    ],
                    'newsletter' => [
                        'label' => 'Newsletter',
                        'link' => route('admin.newsletter'),
                    ],
                    'deleted-accounts' => [
                        'label' => 'Deleted accounts',
                        'link' => route('admin.deleted-accounts'),
                    ],
                ],
                'icon' => 'users',
            ],
            'profile' => [
                'label' => 'Profile',
                'link' => route('admin.profile'),
                'icon' => 'user-circle',
            ],
        ],
        'user' => [
            'dashboard' => [
                'label' => 'My View',
                'link' => route('user.dashboard'),
                'icon' => 'rectangle-group',
            ],
            'mass-bookings' => [
                'label' => 'Mass bookings',
                'link' => route('user.mass-bookings'),
                'icon' => 'book-open',
            ],
            'appointments' => [
                'label' => 'Appointments',
                'link' => route('user.appointments'),
                'icon' => 'calendar-days',
            ],
            'transactions' => [
                'label' => 'Payments & receipts',
                'link' => route('user.transactions'),
                'icon' => 'banknotes',
            ],
            'pledges' => [
                'label' => 'My pledges',
                'link' => route('user.pledges'),
                'icon' => 'hand-raised',
            ],
            // Only for an account holding an office there - the same question
            // the page asks on the way in, so the link and the page never
            // disagree. A zone and the societies share one screen; the zone
            // gets its own item because a member only ever has the one.
            'zone' => [
                'label' => 'My zone',
                'link' => $officeZone ? route('user.society', ['society' => $officeZone->id]) : null,
                'icon' => 'map-pin',
                'check' => $officeZone !== null,
            ],
            'outstation' => [
                'label' => 'My outstation',
                'link' => $officeOutstation ? route('user.society', ['society' => $officeOutstation->id]) : null,
                'icon' => 'building-library',
                'check' => $officeOutstation !== null,
            ],
            'society' => [
                'label' => 'My society',
                'link' => $officeSociety ? route('user.society', ['society' => $officeSociety->id]) : null,
                'icon' => 'user-group',
                'check' => $officeSociety !== null,
            ],
            // An administrator's profile, security and account live on the admin
            // profile. Here they get the way back instead of a second copy.
            'administration' => [
                'label' => 'Administration',
                'link' => route('admin.dashboard'),
                'icon' => 'shield-check',
                'check' => (bool) auth()->user()?->isAdmin(),
            ],
            'profile' => [
                'label' => 'Profile',
                'link' => route('user.profile'),
                'icon' => 'user-circle',
                'check' => ! auth()->user()?->isAdmin(),
            ],
            'account' => [
                'label' => 'Account',
                'check' => ! auth()->user()?->isAdmin(),
                'children' => [
                    'account-settings' => [
                        'label' => 'Preferences',
                        'link' => route('user.account-settings'),
                    ],
                    'security-settings' => [
                        'label' => 'Security',
                        'link' => route('user.security-settings'),
                    ],
                    'download-data' => [
                        'label' => 'Download my data',
                        'link' => route('user.download-data'),
                        'check' => app(AccountDataExportService::class)->isEnabled(),
                    ],
                    'delete-account' => [
                        'label' => 'Delete account',
                        'link' => route('user.delete-account'),
                    ],
                ],
                'icon' => 'cog-6-tooth',
            ],
        ],
        // The public header, grouped so it fits one row on a desktop and a short
        // drawer on a phone. Harvest sits under About and Support Us rather than
        // taking a slot of its own.
        'site' => [
            'header' => [
                'about' => ['label' => 'Parish', 'children' => [
                    'about' => ['label' => 'The Parish', 'link' => route('about')],
                    'history' => ['label' => 'Parish history', 'link' => route('about.history')],
                    'clergy' => ['label' => 'Clergy', 'link' => route('about.clergy')],
                    'outstations' => ['label' => 'Outstations', 'link' => route('outstations'), 'check' => app(OutstationService::class)->hasPublished()],
                    'programmes' => ['label' => 'Parish programmes', 'link' => route('programmes'), 'check' => app(ParishProgrammeService::class)->hasPublished()],
                    'register' => ['label' => 'Register with the parish', 'link' => route('parish-register')],
                    'societies' => ['label' => 'Societies', 'link' => route('societies')],
                    'zones' => ['label' => 'Zones', 'link' => route('zones'), 'check' => app(ZoneService::class)->hasPublicZones()],
                    'find-me' => ['label' => 'Find a parishioner', 'link' => route('find-me'), 'check' => app(DirectoryService::class)->isEnabled()],
                    'parish-office' => ['label' => 'Parish office', 'link' => route('parish-office')],
                    'catechist' => ['label' => 'Catechist office', 'link' => route('catechist-office')],
                    'harvest' => ['label' => 'Harvest & Bazaar', 'link' => route('harvest')],
                ]],
                'sacraments' => ['label' => 'Sacraments', 'children' => [
                    'sacraments' => ['label' => 'The sacraments', 'link' => route('sacraments')],
                    'learn-the-faith' => ['label' => 'Learn the faith', 'link' => route('teachings')],
                ]],
                'mass' => ['label' => 'Mass & Liturgy', 'children' => [
                    'mass' => ['label' => 'Mass & Liturgy', 'link' => route('mass')],
                    'times' => ['label' => 'Mass times', 'link' => route('mass.times')],
                    'readings' => ['label' => 'Daily readings', 'link' => route('mass.readings')],
                    'prayers' => ['label' => 'Catholic prayers', 'link' => route('prayers')],
                ]],
                'media' => ['label' => 'Media', 'children' => [
                    'news' => ['label' => 'News', 'link' => route('blog.index')],
                    'events' => ['label' => 'Events', 'link' => route('events')],
                    'notices' => ['label' => 'Announcements', 'link' => route('notices')],
                    'activities' => ['label' => 'Activities', 'link' => route('activities')],
                    'vatican-news' => ['label' => 'Vatican News', 'link' => route('vatican-news')],
                    'calendar' => ['label' => 'Calendar', 'link' => route('calendar')],
                    'banns-and-knighthood' => ['label' => 'Banns & Knighthood', 'link' => route('banns')],
                    'vacancies' => ['label' => 'Vacancies', 'link' => route('vacancies')],
                ]],
                'support' => ['label' => 'Support Us', 'children' => [
                    'give' => ['label' => 'Give', 'link' => route('give')],
                    'tithe' => ['label' => 'Tithe', 'link' => route('give', ['purpose' => 'tithe'])],
                    'pledge' => ['label' => 'Pledge redemption', 'link' => route('give', ['purpose' => 'pledge'])],
                    'projects' => ['label' => 'Parish projects', 'link' => route('projects')],
                    'harvest' => ['label' => 'Harvest levy', 'link' => route('harvest')],
                ]],
                'contact' => ['label' => 'Contact', 'link' => route('contact')],
            ],
        ],
    ];

    // OUTPUT VARIABLE ASSIGNMENT
    if (! $output = data_get($construct, $key)) {
        return [];
    }
    // RESOLVE STRICT MODE
    if ($strict) {
        $output = kNavigationStrictAction($output, $key);
    }

    // RETURN OUTPUT
    return $output;
}

/**
 * Filter navigation links, dropping anything the current page should not show and
 * marking what is active.
 *
 * A branch with a falsy "check" key disappears — that is how a feature behind a
 * site-config switch hides its own menu entry. A parent with no surviving children
 * disappears with them, so the sidebar never shows an empty group.
 *
 * In the admin workspace a branch also disappears when the signed-in account has no
 * gate over it. This is the *same* question `UserService::pageAccess()` asks on the
 * way into the page, which is what stops a page being visible but forbidden, or
 * reachable but hidden. It is a courtesy, not the boundary: hiding a link protects
 * nothing on its own, so the page still refuses the request itself.
 *
 * @param  array  $construct  The navigation structure.
 * @param  string  $key  The navigation set being filtered. Only 'admin' is gated.
 * @return array Filtered navigation links.
 */
function kNavigationStrictAction(array $construct, string $key = ''): array
{
    if (! $construct) {
        return [];
    }
    // ||||||||||||||||||||||||||||||||||||||||||||||||||||||||
    // GATES ONLY APPLY TO THE ADMIN WORKSPACE, AND ONLY TO A SIGNED-IN ACCOUNT.
    $gated = $key === 'admin' && auth()->check();
    // ||||||||||||||||||||||||||||||||||||||||||||||||||||||||
    $output = [];
    // |||
    foreach ($construct as $index => $item) {
        // RESOLVE CHECK KEY VALUE.
        if (! data_get($item, 'check', true)) {
            continue;
        }
        // ||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
        // ASSIGN CHILDREN
        $children = data_get($item, 'children');

        // RESOLVE GATE. Only a leaf answers for itself. A branch is decided by its
        // children — it survives if any of them do, which the empty-children check
        // further down is what enforces. Gating the branch here as well would hide a
        // group whose child was granted on its own.
        if ($gated && ! $children && ! kGate($index)) {
            continue;
        }

        // ASSIGN LINK
        $link = data_get($item, 'link');

        // ASSIGN ICON
        $item['icon'] = data_get($item, 'icon', 'stop');

        // Spa
        $item['spa'] = data_get($item, 'spa', true);

        // RESOLVE PARENT ACTIVE LINK
        $item['active'] = kCheckActiveTitle($index);

        // ||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
        // CHILDREN
        if ($children) {
            // REBUILT RATHER THAN FILTERED IN PLACE: a child that fails its check or
            // its gate has to actually leave the array. Skipping over it only misses
            // the spa and active keys — the entry itself would still be rendered.
            $item['children'] = [];

            foreach ($children as $childKey => $child) {
                // RESOLVE EMPTY LINKS AND CHILD CHECK KEY
                if (
                    ! data_get($child, 'check', true) ||
                    ! data_get($child, 'link')
                ) {
                    continue;
                }

                // RESOLVE CHILD GATE
                if ($gated && ! kGate("{$index}.{$childKey}")) {
                    continue;
                }

                // RESOLVE CHILD SPA
                $child['spa'] = data_get($child, 'spa', true);

                // RESOLVE CHILD ACTIVE LINK
                $child['active'] = $item['active'] && kCheckActiveTitle($childKey, false);

                $item['children'][$childKey] = $child;
            }
            // CHECK IF CHILDREN IS EMPTY
            if (! $item['children']) {
                continue;
            }
        }
        // CHECK PARENT LINK
        elseif (! $link) {
            continue;
        }

        // ASSIGN ITEM TO OUTPUT
        $output[$index] = $item;
    }

    return $output;
}

/**
 * Check if a page title matches the given page slug.
 *
 * @param  string  $page  The page slug to check.
 * @param  bool  $checkParent  Whether to check parent title or child.
 * @param  string  $pageTitle  Optional full page title to compare against.
 */
function kCheckActiveTitle(string $page, bool $checkParent = true, string $pageTitle = ''): bool
{
    $pageTitle = explode(' / ', $pageTitle ?: config('_setups.title'));

    return $checkParent ?
        kTextCompare(kSlug($pageTitle[0]), $page) :
        kTextCompare(kSlug(data_get($pageTitle, 1, '')), $page);
}

// |||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
// SITE TITLE

/**
 * Set the site title with optional child, grandchild, print, and subtitle.
 *
 * The title is not just a heading: kCheckActiveTitle() reads it back to decide which
 * sidebar entry is highlighted, so the parent segment must match the nav key.
 *
 * @param  string|null  $print  Alternative title for printing.
 * @param  string|null  $subtitle  Optional subtitle.
 * @param  bool  $format  Title-case the segments. Pass false for hand-written
 *                        titles — title-casing mangles acronyms ("UI/UX" -> "Ui/Ux").
 */
function kSetSiteTitle(string $parent, ?string $child = null, ?string $grandchild = null, ?string $print = null, ?string $subtitle = null, bool $format = true): void
{
    // CREATE ARRAY
    $titleArray = ['parent' => $parent, 'child' => $child, 'grandchild' => $grandchild];
    // SETUP TITLE
    $title = collect($titleArray)
        ->map(fn ($value) => $format ? kBreakText($value) : $value)
        ->filter()
        ->implode(' / ');
    // ||||||||||||||||||||||||||||||||||||||||||||||||||||||
    $data = ['_setups.title' => $title];
    // TITLE PRINT ALTERNATIVE: for title print
    if ($print) {
        $data['_setups.title-print-alternative'] = $print;
    }
    // SUBTITLE
    if ($subtitle) {
        $data['_setups.subtitle'] = $subtitle;
    }
    // CHECK AND ADD TITLE TO METADATA
    if (! config('_setups.metadata.title')) {
        kSetMetaData(title: $data['_setups.title']);
    }
    // ASSIGN DATA TO CONFIG
    config($data);
}

if (! function_exists('kSetMetaData')) {
    /**
     * Set or override page metadata in config(_setups.metadata).
     *
     * @param  mixed  ...$rest  Associative key/value metadata overrides.
     */
    function kSetMetaData(...$rest): void
    {
        $currentData = [
            'title' => config('_setups.metadata.title'),
            'key' => config('_setups.metadata.key'),
            'description' => config('_setups.metadata.description'),
            'image' => config('_setups.metadata.image'),
            'type' => 'site',
            'url' => config('_setups.metadata.url') ?? config('app.url'),
        ];
        // ASSIGN TO LARAVEL CONFIG
        config(['_setups.metadata' => [...$currentData, ...$rest]]);
    }
}

/**
 * Deconstruct the current site title into an associative array.
 *
 * @return array ['parent' => string, 'child' => string|null, 'grandchild' => string|null]
 */
function kDestructSiteTitle(): array
{
    // GET CURRENT TITLE
    $currentTitle = config('_setups.title');
    $destruct = explode(' / ', $currentTitle);
    // MAKE ASSOCIATIVE ARRAY
    $combine = array_combine(['parent', 'child', 'grandchild'], array_pad($destruct, 3, null));

    // RETURN
    return collect($combine)->filter()->toArray();
}

/**
 * Return the site title for printing purposes.
 */
function kPrintSiteTitle(): string
{
    // RETURN ALTERNATIVE
    if ($alternative = config('_setups.title-print-alternative')) {
        return $alternative;
    }
    // USE ACTUAL TITLE
    $destruct = kDestructSiteTitle();
    // CHECK IF EMPTY
    if (! $destruct) {
        return '';
    }

    $parent = $destruct['parent'] ?? '';
    $child = $destruct['child'] ?? null;
    $grandchild = $destruct['grandchild'] ?? null;

    // RETURN: the deepest two segments, so a long trail stays readable
    return match (true) {
        $grandchild !== null => $child.' / '.$grandchild,
        $child !== null => $parent.' / '.$child,
        default => $parent,
    };
}

/**
 * Update the site title dynamically.
 *
 * @param  mixed  ...$rest  Additional title segments.
 */
function kUpdateSiteTitle(...$rest): void
{
    // GET DESTRUCT
    $title = kDestructSiteTitle();
    // UPDATE TITLE CONFIG
    kSetSiteTitle(...[...$title, ...$rest]);
}

/**
 * Pause the display of the site title.
 */
function kPauseSiteTitle(): void
{
    config(['_setups.show-title' => false]);
}

// ||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
// BREADCRUMB

/**
 * The trail of the current page, read back out of the site title.
 *
 * kSetSiteTitle() already names where a page sits — "Users / users" — and the
 * sidebar tree already knows what each of those segments links to. This walks the
 * one against the other rather than asking a page to declare its ancestry twice,
 * which is what keeps a renamed menu entry from leaving a stale crumb behind.
 *
 * A segment that matches nothing in the tree still appears, unlinked. That is the
 * common case for a record's own name — "Users / users / Ada Lovelace" — and it
 * is also the graceful failure when a title segment and a nav key drift apart.
 *
 * @param  string|null  $key  Workspace tree to resolve against. Defaults to the one
 *                            the current route belongs to.
 * @return array<int, array{label: string, link: string|null, icon: string|null}>
 */
function kBreadcrumbTrail(?string $key = null): array
{
    $segments = kDestructSiteTitle();

    if (! $segments) {
        return [];
    }

    $key ??= str_starts_with((string) request()->route()?->getName(), 'admin.') ? 'admin' : 'user';

    // Unfiltered: a crumb is a description of where the page is, and the page has
    // already been gated on the way in. Running the strict filter here would drop
    // the parent of a screen reached by a direct link and orphan the trail.
    $branch = kPageNavigationLinks($key, strict: false);

    $trail = [];

    foreach ($segments as $segment) {
        $slug = kSlug($segment);

        // The tree is keyed by slug, but a label that was written out in full —
        // "Activity logs" against a key of "activity-logs" — matches either way.
        $match = data_get($branch, $slug) ?: collect($branch)
            ->first(fn ($entry) => is_array($entry) && kTextCompare(kSlug($entry['label'] ?? ''), $slug));

        $link = data_get($match, 'link');

        // A parent has no screen of its own — "Users" is a heading over Admins, Roles
        // and the rest — and a crumb that cannot be clicked is a crumb that looks
        // broken. It goes where the sidebar entry goes: the first of its children this
        // account can actually open, taken from the gated tree so it never points at a
        // page that would answer 404.
        if (! $link && data_get($match, 'children')) {
            $link = collect(data_get(kPageNavigationLinks($key, strict: true), "{$slug}.children", []))
                ->pluck('link')
                ->filter()
                ->first();
        }

        $trail[] = [
            'label' => $segment,
            'link' => $link,
            'icon' => data_get($match, 'icon'),
        ];

        // Descend, so "users" is looked for under "users" rather than at the root.
        $branch = data_get($match, 'children', []);
    }

    // The page you are on is not somewhere to navigate to.
    $trail[array_key_last($trail)]['link'] = null;

    return $trail;
}

// ||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
// BACK FORWARD LINKS

/**
 * Set the "back" or "forward" link configuration.
 */
function kBackForwardLink(string $routeName, array $params = [], bool $forward = false, string $label = 'Back', bool $spa = true): void
{
    $array = [
        'route' => route($routeName, $params),
        'label' => $label,
        'spa' => $spa,
        'forward' => $forward,
    ];
    config(['_setups.back-forward-link' => $array]);
}

// ||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||||
// LINK BUILDERS

/**
 * Build navigation links from an array of values.
 *
 * @param  array  $data  Array of values for the links.
 * @param  string  $route  Route name.
 * @param  string  $param  Route parameter key.
 */
function kBuildLink(array $data, string $route, string $param): array
{
    $links = [];
    foreach ($data as $value) {
        // CHECK VALUE
        if (! $value) {
            continue;
        }
        // BUILD LINK
        $links[$value] = [
            'label' => kBreakText($value),
            'link' => route($route, [$param => $value]),
        ];
    }

    return $links;
}

/**
 * Generate a pre-configured link set based on a name.
 *
 * Register a tab strip once in $configMap and every page that renders it stays in
 * step — a filter bar built from an enum, say.
 */
function kLinkBuilder(string $name): array
{
    $links = [];

    $configMap = [

    ];

    if (! $config = data_get($configMap, $name)) {
        return $links;
    }

    // Add links from main data
    $links = array_merge($links, kBuildLink($config['data'], $config['route'], $config['param']));

    return $links;
}
