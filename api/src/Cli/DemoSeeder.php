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
use MyCms\Application\Settings\SettingsService;
use MyCms\Domain\Clock;
use MyCms\Domain\Content\Access;
use MyCms\Domain\Content\ArticleStatus;
use MyCms\Domain\Content\BlockPosition;
use MyCms\Domain\Content\BlockType;
use MyCms\Domain\Content\MenuItemType;
use MyCms\Infrastructure\Cache\ContentCache;
use MyCms\Infrastructure\Database\Database;

/**
 * Dati di esempio (§11): categorie su 2 livelli, circa 30 articoli (con tabelle e video incorporati),
 * tag, menu con i tipi di voce disponibili, blocchi, impostazioni e qualche redirect. Tutto passa dai
 * servizi applicativi, come dal pannello. Album e foto arrivano con la media library (F3).
 *
 * Testi inventati e generati in modo deterministico: il repository è pubblico, niente dati reali.
 */
final readonly class DemoSeeder
{
    /** Tabelle dei contenuti svuotate da --fresh (gli utenti restano). */
    public const CONTENT_TABLES = ['article_tag', 'articles', 'tags', 'menu_items', 'categories', 'blocks', 'redirects', 'not_found_log', 'settings'];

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
        private ContentCache $cache,
        private Database $db,
        private Clock $clock,
    ) {}

    public function hasContent(): bool
    {
        return (int) $this->db->fetchValue('SELECT (SELECT COUNT(*) FROM articles) + (SELECT COUNT(*) FROM categories) + (SELECT COUNT(*) FROM menu_items)') > 0;
    }

    public function wipeContent(): void
    {
        $this->db->execute('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach (self::CONTENT_TABLES as $table) {
                $this->db->execute("DELETE FROM `{$table}`");
            }
        } finally {
            $this->db->execute('SET FOREIGN_KEY_CHECKS = 1');
        }
        $this->db->execute("DELETE FROM audit_log WHERE entity_type IN ('article', 'category', 'tag', 'menu_item', 'block', 'redirect', 'settings')");
        $this->cache->clear();
    }

    /**
     * @return array<string, int> elementi creati per tipo
     */
    public function seed(): array
    {
        mt_srand(20261112);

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

        $ids = [];
        $count = 0;
        $start = $this->clock->now()->modify('-300 days');
        foreach ($plan as $categoryId => $titles) {
            foreach ($titles as $title) {
                $publishedAt = $start->modify('+' . (++$count * 9) . ' days');
                $ids[$title] = $this->articles->create($this->article($title, $categoryId, $count, $publishedAt), null)->id;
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
        $item('Album', MenuItemType::AlbumIndex);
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
        $block('Dove trovarmi', BlockType::SocialLinks, BlockPosition::Footer);

        $this->redirects->create('/vecchio-blog', '/moto', 301, null);
        $this->redirects->create('/index.php?option=com_content&view=article&id=1', '/chi-sono', 301, null);
        $this->redirects->create('/pagina-rimossa', '', 410, null);

        return [
            'categorie' => 10,
            'articoli' => $count + 2,
            'tag' => (int) $this->db->fetchValue('SELECT COUNT(*) FROM tags'),
            'voci di menu' => (int) $this->db->fetchValue('SELECT COUNT(*) FROM menu_items'),
            'blocchi' => 4,
            'redirect' => 3,
        ];
    }

    private function article(string $title, int $categoryId, int $n, ?DateTimeImmutable $publishedAt, ArticleStatus $status = ArticleStatus::Published): ArticleData
    {
        $intro = '<p>' . $this->sentences(2) . '</p>';
        $body = '<h2>Appunti</h2><p>' . $this->sentences(4) . '</p><p>' . $this->sentences(3) . '</p>';
        if ($n % 4 === 0) {
            $body .= '<table><thead><tr><th scope="col">Tappa</th><th scope="col">Km</th><th scope="col">Ore</th></tr></thead><tbody>'
                . '<tr><td>Partenza</td><td>0</td><td>8:00</td></tr><tr><td>Passo</td><td>' . (60 + $n) . '</td><td>10:30</td></tr>'
                . '<tr><td>Arrivo</td><td>' . (140 + $n) . '</td><td>15:00</td></tr></tbody></table>';
        }
        if ($n % 5 === 0) {
            $body .= '<iframe src="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ" width="560" height="315" title="Video di esempio" allowfullscreen></iframe>';
        }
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
        );
    }

    private function sentences(int $count): string
    {
        $result = [];
        for ($i = 0; $i < $count; ++$i) {
            $result[] = self::SENTENCES[mt_rand(0, \count(self::SENTENCES) - 1)];
        }

        return htmlspecialchars(implode(' ', $result), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private function tagId(string $slug): int
    {
        return (int) $this->db->fetchValue('SELECT id FROM tags WHERE slug = ?', [$slug]);
    }
}
