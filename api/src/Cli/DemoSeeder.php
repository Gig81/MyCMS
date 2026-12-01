<?php

declare(strict_types=1);

namespace MyCms\Cli;

use DateTimeImmutable;
use MyCms\Application\Content\ArticleData;
use MyCms\Application\Content\ArticleService;
use MyCms\Application\Content\BlockData;
use MyCms\Application\Content\BlockService;
use MyCms\Application\Content\CategoryData;
use MyCms\Application\Content\CategoryService;
use MyCms\Application\Content\MenuItemData;
use MyCms\Application\Content\MenuItemService;
use MyCms\Application\Content\RedirectService;
use MyCms\Application\Media\AlbumData;
use MyCms\Application\Media\AlbumService;
use MyCms\Application\Media\MediaService;
use MyCms\Application\Settings\SettingsService;
use MyCms\Domain\Clock;
use MyCms\Domain\Content\Access;
use MyCms\Domain\Content\ArticleStatus;
use MyCms\Domain\Content\BlockPosition;
use MyCms\Domain\Content\BlockType;
use MyCms\Domain\Content\MenuItemType;
use MyCms\Domain\Content\Slug;
use MyCms\Domain\User\Role;
use MyCms\Http\Presenter\MediaPresenter;
use MyCms\Infrastructure\Cache\ContentCache;
use MyCms\Infrastructure\Database\Database;
use MyCms\Infrastructure\Media\MediaStorage;
use MyCms\Infrastructure\Persistence\UserRepository;
use MyCms\Infrastructure\Security\PasswordHasher;

/**
 * Dati di esempio (§11): categorie su 2 livelli, circa 30 articoli (con tabelle e video incorporati),
 * tag, menu con i tipi di voce disponibili, blocchi, impostazioni e qualche redirect. Tutto passa dai
 * servizi applicativi, come dal pannello; le foto sono immagini generate con GD e caricate come da un upload.
 *
 * Testi inventati e generati in modo deterministico: il repository è pubblico, niente dati reali.
 */
final readonly class DemoSeeder
{
    /** Tabelle dei contenuti svuotate da --fresh (gli utenti restano). */
    public const CONTENT_TABLES = [
        'article_tag', 'articles', 'tags', 'menu_items', 'categories', 'blocks', 'redirects', 'not_found_log', 'settings',
        'media_usage', 'album_photos', 'albums', 'media', 'visit_log', 'visit_counters', 'visit_countries',
    ];

    /** Utente registrato di prova, con una password nota: solo per lo sviluppo e gli E2E. */
    public const DEMO_USER = 'socio';
    public const DEMO_PASSWORD = 'Password-socio-di-prova';

    /** Album di esempio: titolo, data, numero di foto (20 in tutto, §11). */
    private const ALBUMS = [
        ['Dolomiti in moto', '2026-07-12', 8],
        ['Contest invernale', '2026-01-24', 6],
        ['Notte delle Perseidi', '2026-08-12', 6],
    ];

    private const SENTENCES = [
        'La strada saliva tra i castagni, con l\'asfalto ancora umido della notte.',
        'Al rifugio il gestore ci ha offerto un caffè e qualche consiglio sul meteo.',
        'Il dipolo, teso tra due pali, ha funzionato meglio del previsto.',
        'Sul quaderno di stazione ho annotato ogni collegamento con l\'ora UTC.',
        'Il cielo si è aperto verso mezzanotte e la Via Lattea era nitida.',
        'Prima di partire conviene controllare catena, pressione delle gomme e livelli.',
        'Il passo era chiuso per neve, così abbiamo cambiato itinerario.',
        'Con il telescopio da 150 mm i dettagli della Luna erano sorprendenti.',
        'La propagazione sui 20 metri è rimasta aperta fino al tramonto.',
        'Il paese sembrava deserto, ma la trattoria in piazza era piena.',
        'Ho sostituito il cavo coassiale e il rapporto di onde stazionarie è sceso.',
        'Una sosta al lago ci ha permesso di riposare le gambe e scattare qualche foto.',
        'Le note di questo diario servono soprattutto a me, per ricordare cosa ha funzionato.',
        'Il vento in quota rendeva difficile tenere la moto in traiettoria.',
        'Abbiamo montato l\'antenna verticale in meno di mezz\'ora.',
        'Saturno era basso sull\'orizzonte, ma gli anelli si distinguevano bene.',
    ];

    private const TAGS = ['Alpi', 'Lago', 'Montagna', 'Officina', 'Antenne', 'HF', 'Contest', 'Luna', 'Pianeti', 'Diario', 'Viaggi', 'Fotografia'];

    public function __construct(
        private CategoryService $categories,
        private ArticleService $articles,
        private MenuItemService $menu,
        private BlockService $blocks,
        private SettingsService $settings,
        private RedirectService $redirects,
        private MediaService $media,
        private AlbumService $albums,
        private MediaStorage $storage,
        private ContentCache $cache,
        private Database $db,
        private Clock $clock,
        private UserRepository $users,
        private PasswordHasher $hasher,
    ) {}

    /**
     * Utente registrato per provare l'area riservata (anche negli E2E). Password nota: solo sviluppo.
     *
     * @return int 1 se creato, 0 se esisteva già
     */
    private function demoUser(): int
    {
        if ($this->users->findByLogin(self::DEMO_USER) !== null) {
            return 0;
        }
        $this->users->insert([
            'username' => self::DEMO_USER,
            'email' => self::DEMO_USER . '@example.com',
            'display_name' => 'Socio di prova',
            'password_hash' => $this->hasher->hash(self::DEMO_PASSWORD),
            'role' => Role::Registered,
        ], $this->clock->now());

        return 1;
    }

    public function hasContent(): bool
    {
        return (int) $this->db->fetchValue('SELECT (SELECT COUNT(*) FROM articles) + (SELECT COUNT(*) FROM categories) + (SELECT COUNT(*) FROM menu_items)') > 0;
    }

    public function wipeContent(): void
    {
        foreach ($this->db->fetchAll('SELECT storage_path FROM media') as $row) {
            $this->storage->deleteDirectory((string) $row['storage_path']);
        }
        $this->db->execute('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach (self::CONTENT_TABLES as $table) {
                $this->db->execute("DELETE FROM `{$table}`");
            }
        } finally {
            $this->db->execute('SET FOREIGN_KEY_CHECKS = 1');
        }
        $this->db->execute("DELETE FROM audit_log WHERE entity_type IN ('article', 'category', 'tag', 'menu_item', 'block', 'redirect', 'settings', 'media', 'album')");
        $this->cache->clear();
    }

    /**
     * @return array<string, int> elementi creati per tipo
     */
    public function seed(): array
    {
        mt_srand(20261112);

        // Album con foto generate: alcune immagini servono anche ad articoli e slide della home.
        $photos = [];
        $albumIds = [];
        $firstAlbum = 0;
        foreach (self::ALBUMS as $a => [$title, $date, $count]) {
            $albumIds[$a] = $this->albums->create(new AlbumData($title, '', '<p>' . $this->sentences(2) . '</p>', $date, Access::Public, true, null), null)->id;
            $firstAlbum = $firstAlbum === 0 ? $albumIds[$a] : $firstAlbum;
            for ($i = 1; $i <= $count; ++$i) {
                $file = $this->photo($title, $i, $a);
                try {
                    $media = $this->media->upload($file, Slug::generate($title) . "-{$i}.jpg", (int) filesize($file), "{$title}, foto {$i}", $albumIds[$a], null);
                } finally {
                    @unlink($file);
                }
                $photos[] = MediaPresenter::media($media);
            }
        }
        $first = \array_slice($photos, 0, 8);
        $this->albums->savePhotos(
            $firstAlbum,
            array_map(static fn(array $p, int $i): array => ['media_id' => (int) $p['id'], 'caption' => $i === 0 ? 'Partenza all\'alba' : ''], $first, array_keys($first)),
            (int) $photos[2]['id'],
            null,
        );

        $this->settings->update([
            'site.title' => 'MyCms demo',
            'site.tagline' => 'Viaggi in moto, radio e cielo notturno',
            'site.footer_html' => '<p>Sito di esempio generato da <code>bin/mycms seed:demo</code>.</p>',
            'seo.default_description' => 'Diario di viaggi in moto, esperimenti radio e osservazioni astronomiche.',
            'social.links' => [
                ['network' => 'github', 'url' => 'https://github.com/esempio', 'label' => 'GitHub'],
                ['network' => 'qrz', 'url' => 'https://www.qrz.com/db/N0CALL', 'label' => 'QRZ'],
                ['network' => 'instagram', 'url' => 'https://www.instagram.com/esempio', 'label' => 'Instagram'],
            ],
            'contact.recipient_email' => 'contatti@example.com',
            'contact.intro_html' => '<p>Per domande sui viaggi o sulla radio scrivimi qui sotto.</p>',
            'contact.privacy_html' => '<p>I dati inviati servono solo a risponderti e vengono cancellati dopo 12 mesi.</p>',
            'home.slides' => [
                ['media_id' => (int) $photos[0]['id'], 'title' => 'In viaggio sulle Dolomiti', 'link' => '/album/dolomiti-in-moto'],
                ['media_id' => (int) $photos[8]['id'], 'title' => 'Il contest invernale', 'link' => '/album/contest-invernale'],
                ['media_id' => (int) $photos[14]['id'], 'title' => 'Stelle cadenti', 'link' => ''],
            ],
        ], null);

        $cat = fn(string $title, ?int $parent = null, Access $access = Access::Public, string $description = ''): int => $this->categories->create(
            new CategoryData($title, '', $parent, $description, $access, true, ''),
            null,
        )->id;
        $moto = $cat('Moto', null, Access::Public, '<p>Viaggi, itinerari e lavori in officina.</p>');
        $viaggi = $cat('Viaggi', $moto);
        $officina = $cat('Officina', $moto);
        $radio = $cat('Radio', null, Access::Public, '<p>Antenne, collegamenti e contest.</p>');
        $antenne = $cat('Antenne', $radio);
        $contest = $cat('Contest', $radio);
        $cielo = $cat('Astronomia', null, Access::Public, '<p>Osservazioni del cielo notturno.</p>');
        $osservazioni = $cat('Osservazioni', $cielo);
        $diario = $cat('Diario');
        $soci = $cat('Area soci', null, Access::Registered, '<p>Contenuti riservati agli utenti registrati.</p>');

        $plan = [
            $viaggi => ['Giro del lago', 'Passo dello Stelvio', 'Tre giorni in Appennino', 'Verso il mare d\'inverno', 'Strade bianche in Toscana'],
            $officina => ['Cambio dell\'olio passo per passo', 'Tensione della catena', 'Gomme: quando cambiarle'],
            $moto => ['Perché viaggio in moto'],
            $antenne => ['Un dipolo per i 40 metri', 'Verticale portatile', 'Misure di ROS con l\'analizzatore'],
            $contest => ['Il mio primo contest', 'Log e punteggi'],
            $radio => ['Come ho iniziato con la radio'],
            $osservazioni => ['La Luna al primo quarto', 'Saturno in opposizione', 'Una notte di stelle cadenti', 'Giove e i suoi satelliti'],
            $cielo => ['Scegliere il primo telescopio'],
            $diario => ['Benvenuto', 'Chi sono', 'Note sul sito', 'Progetti per il prossimo anno', 'Letture d\'inverno'],
            $soci => ['Tracce GPS dei percorsi', 'Calendario delle uscite'],
        ];

        // Un file audio generato ("CQ" in Morse) per provare il player (P19) nel testo e nella colonna destra.
        $wav = $this->morseWav('CQ CQ');
        try {
            $audio = MediaPresenter::media($this->media->upload($wav, 'cq-in-morse.wav', (int) filesize($wav), 'Chiamata CQ in Morse', null, null));
        } finally {
            @unlink($wav);
        }
        $special = [
            'Come ho iniziato con la radio' => [
                'sidebar' => ['mode' => 'append', 'show_visits' => true, 'blocks' => [
                    ['type' => 'audio', 'title' => 'Ascolta una chiamata', 'config' => ['media_id' => (int) $audio['id'], 'caption' => 'CQ in Morse a 600 Hz']],
                    ['type' => 'gallery', 'title' => 'Dal contest', 'config' => ['media_ids' => array_map(static fn(array $p): int => (int) $p['id'], array_slice($photos, 8, 4))]],
                ]],
                'html' => '<h2>Una chiamata in Morse</h2><audio src="' . htmlspecialchars((string) $audio['html_src'], ENT_QUOTES) . '" controls preload="metadata"></audio>',
            ],
        ];

        $ids = [];
        $count = 0;
        $start = $this->clock->now()->modify('-300 days');
        foreach ($plan as $categoryId => $titles) {
            foreach ($titles as $title) {
                $publishedAt = $start->modify('+' . (++$count * 9) . ' days');
                $image = $count % 3 === 0 ? $photos[$count % \count($photos)] : null;
                $ids[$title] = $this->articles->create($this->article($title, $categoryId, $count, $publishedAt, image: $image, sidebar: $special[$title]['sidebar'] ?? null, extraHtml: $special[$title]['html'] ?? ''), null)->id;
            }
        }
        // Una bozza e una pubblicazione programmata (non visibili sul sito).
        $this->articles->create($this->article('Bozza: viaggio in Corsica', $viaggi, 90, null, ArticleStatus::Draft), null);
        $this->articles->create($this->article('Programmato: eclissi parziale', $osservazioni, 91, $this->clock->now()->modify('+20 days')), null);

        $item = fn(string $title, MenuItemType $type, ?int $target = null, ?int $parent = null, string $url = '', Access $access = Access::Public): int => $this->menu->create(
            new MenuItemData($title, '', $parent, $type, $target, $url, true, $access, true),
            null,
        )->id;
        $item('Home', MenuItemType::Home, $ids['Benvenuto'] ?? null);
        $motoItem = $item('Moto', MenuItemType::CategoryBlog, $moto);
        $item('Viaggi', MenuItemType::CategoryBlog, $viaggi, $motoItem);
        $item('Officina', MenuItemType::CategoryList, $officina, $motoItem);
        $item('Radio', MenuItemType::CategoryBlog, $radio);
        $cieloItem = $item('Cielo', MenuItemType::CategoryBlog, $cielo);
        $item('Tag: Luna', MenuItemType::Tag, $this->tagId('luna'), $cieloItem);
        $item('Diario', MenuItemType::CategoryList, $diario);
        $albumItem = $item('Foto', MenuItemType::AlbumIndex);
        $item('Dolomiti', MenuItemType::Album, $firstAlbum, $albumItem);
        $about = $item('Chi sono', MenuItemType::Article, $ids['Chi sono'] ?? null);
        $item('Contatti', MenuItemType::Contact, null, $about);
        $item('Codice su GitHub', MenuItemType::ExternalUrl, null, $about, 'https://github.com/esempio');
        $item('Area soci', MenuItemType::CategoryBlog, $soci, null, '', Access::Registered);

        $block = fn(string $title, BlockType $type, BlockPosition $position, array $config = [], string $html = ''): int => $this->blocks->create(
            new BlockData($title, true, $type, $position, $config, $html, true, null),
            null,
        )->id;
        $block('Chi sono', BlockType::Html, BlockPosition::Sidebar, [], '<p>Motociclista, radioamatore e astrofilo per passione. Qui raccolgo appunti e racconti.</p>');
        $block('Ultimi articoli', BlockType::LatestArticles, BlockPosition::Sidebar, ['count' => 5, 'category_ids' => []]);
        $block('Accedi', BlockType::Login, BlockPosition::Sidebar);
        $block('Visite', BlockType::VisitCounter, BlockPosition::Sidebar, ['show_page' => true, 'show_total' => true, 'show_countries' => true]);
        $block('Dove trovarmi', BlockType::SocialLinks, BlockPosition::Footer);

        $this->redirects->create('/vecchio-blog', '/moto', 301, null);
        $this->redirects->create('/index.php?option=com_content&view=article&id=1', '/chi-sono', 301, null);
        $this->redirects->create('/pagina-rimossa', '', 410, null);

        return [
            'categorie' => 10,
            'articoli' => $count + 2,
            'tag' => (int) $this->db->fetchValue('SELECT COUNT(*) FROM tags'),
            'voci di menu' => (int) $this->db->fetchValue('SELECT COUNT(*) FROM menu_items'),
            'blocchi' => 5,
            'redirect' => 3,
            'album' => \count(self::ALBUMS),
            'foto' => \count($photos),
            'utenti di prova' => $this->demoUser(),
        ];
    }

    /**
     * @param array<string, mixed>|null $image media da inserire nel corpo (MediaPresenter::media)
     */
    /**
     * @param array<string, mixed>|null $image   media da inserire nel corpo (MediaPresenter::media)
     * @param array<string, mixed>|null $sidebar colonna destra personalizzata (P21)
     */
    private function article(string $title, int $categoryId, int $n, ?DateTimeImmutable $publishedAt, ArticleStatus $status = ArticleStatus::Published, ?array $image = null, ?array $sidebar = null, string $extraHtml = ''): ArticleData
    {
        $intro = '<p>' . $this->sentences(2) . '</p>';
        $body = '<h2>Appunti</h2><p>' . $this->sentences(4) . '</p>';
        if ($image !== null) {
            $alt = htmlspecialchars((string) $image['alt'], ENT_QUOTES);
            $body .= '<figure class="align-right"><img src="' . htmlspecialchars((string) $image['html_src'], ENT_QUOTES) . '" alt="' . $alt
                . '" loading="lazy"><figcaption>' . $alt . '</figcaption></figure>';
        }
        $body .= '<p>' . $this->sentences(3) . '</p>';
        if ($n % 4 === 0) {
            $body .= '<table><thead><tr><th scope="col">Tappa</th><th scope="col">Km</th><th scope="col">Ore</th></tr></thead><tbody>'
                . '<tr><td>Partenza</td><td>0</td><td>8:00</td></tr><tr><td>Passo</td><td>' . (60 + $n) . '</td><td>10:30</td></tr>'
                . '<tr><td>Arrivo</td><td>' . (140 + $n) . '</td><td>15:00</td></tr></tbody></table>';
        }
        if ($n % 5 === 0) {
            $body .= '<iframe src="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ" width="560" height="315" title="Video di esempio" allowfullscreen></iframe>';
        }
        $body .= $extraHtml;
        $body .= '<blockquote><p>' . $this->sentences(1) . '</p></blockquote><ul><li>' . $this->sentences(1) . '</li><li>' . $this->sentences(1) . '</li></ul>';
        $tags = [self::TAGS[$n % \count(self::TAGS)], self::TAGS[($n * 7) % \count(self::TAGS)]];

        return new ArticleData(
            title: $title,
            slug: '',
            categoryId: $categoryId,
            introHtml: $intro,
            bodyHtml: $n % 6 === 0 ? '' : $body,
            status: $status,
            isFeatured: $n % 8 === 1,
            access: $n % 13 === 0 ? Access::Registered : Access::Public, // es. "Il mio primo contest"
            publishedAt: $publishedAt,
            metaDescription: '',
            tags: array_values(array_unique($tags)),
            sidebar: $sidebar,
            hasSidebar: $sidebar !== null,
        );
    }

    /** WAV PCM 8 kHz mono con un messaggio in Morse a 600 Hz (circa 20 parole al minuto). */
    private function morseWav(string $text): string
    {
        $codes = ['C' => '-.-.', 'Q' => '--.-'];
        $rate = 8000;
        $unit = (int) ($rate * 0.06);
        $samples = '';
        $tone = static function (int $length) use ($rate): string {
            $out = '';
            for ($i = 0; $i < $length; ++$i) {
                $out .= pack('v', (int) (sin(2 * M_PI * 600 * $i / $rate) * 12000) & 0xFFFF);
            }

            return $out;
        };
        $silence = static fn(int $length): string => str_repeat(pack('v', 0), $length);
        foreach (str_split($text) as $char) {
            if ($char === ' ') {
                $samples .= $silence($unit * 4);
                continue;
            }
            foreach (str_split($codes[$char] ?? '') as $symbol) {
                $samples .= $tone($symbol === '-' ? $unit * 3 : $unit) . $silence($unit);
            }
            $samples .= $silence($unit * 2);
        }
        $data = 'RIFF' . pack('V', 36 + strlen($samples)) . 'WAVE' . 'fmt ' . pack('VvvVVvv', 16, 1, 1, $rate, $rate * 2, 2, 16)
            . 'data' . pack('V', strlen($samples)) . $samples;
        $file = (string) tempnam(sys_get_temp_dir(), 'mycms-cw');
        file_put_contents($file, $data);

        return $file;
    }

    private function sentences(int $count): string
    {
        $result = [];
        for ($i = 0; $i < $count; ++$i) {
            $result[] = self::SENTENCES[mt_rand(0, \count(self::SENTENCES) - 1)];
        }

        return htmlspecialchars(implode(' ', $result), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * Foto di esempio 1600 × 1067: cielo, montagne e un sole, con colori diversi per album e foto.
     */
    private function photo(string $album, int $index, int $palette): string
    {
        $width = 1600;
        $height = 1067;
        $image = imagecreatetruecolor($width, $height);
        if (!$image instanceof \GdImage) {
            throw new \RuntimeException('GD non disponibile.');
        }
        $skies = [[70, 130, 200], [150, 170, 190], [10, 15, 45]];
        [$r, $g, $b] = $skies[$palette % 3];
        for ($y = 0; $y < $height; $y += 8) {
            $t = $y / $height;
            $color = (int) imagecolorallocate($image, self::channel($r + 90 * $t), self::channel($g + 60 * $t), self::channel($b + 40 * $t + $index * 3));
            imagefilledrectangle($image, 0, $y, $width, $y + 8, $color);
        }
        imagefilledellipse($image, 200 + $index * 150, 250, 160, 160, (int) imagecolorallocate($image, 255, self::channel(220 - $palette * 40), 120));
        for ($m = 0; $m < 4; ++$m) {
            $shade = 40 + $m * 25 + $index * 4;
            $peak = mt_rand(300, 1300);
            imagefilledpolygon($image, [$peak - 700, $height, $peak, 420 + $m * 90, $peak + 700, $height], (int) imagecolorallocate($image, self::channel($shade), self::channel($shade + 20), self::channel($shade + 10)));
        }
        imagestring($image, 5, 30, $height - 40, "{$album} - foto {$index}", (int) imagecolorallocate($image, 255, 255, 255));

        $file = (string) tempnam(sys_get_temp_dir(), 'mycms-seed-');
        imagejpeg($image, $file, 88);
        imagedestroy($image);

        return $file;
    }

    /**
     * @return int<0, 255>
     */
    private static function channel(int|float $value): int
    {
        return max(0, min(255, (int) $value));
    }

    private function tagId(string $slug): int
    {
        return (int) $this->db->fetchValue('SELECT id FROM tags WHERE slug = ?', [$slug]);
    }
}
