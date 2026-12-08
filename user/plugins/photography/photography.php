<?php
namespace Grav\Plugin;

use Composer\Autoload\ClassLoader;
use Grav\Common\Page\Interfaces\PageInterface;
use Grav\Common\Plugin;
use Grav\Events\FlexRegisterEvent;
use RocketTheme\Toolbox\Event\Event;

/**
 * Class PhotographyPlugin
 * @package Grav\Plugin
 */
class PhotographyPlugin extends Plugin
{
    public $features = [
        'blueprints' => 0,
    ];

    /**
     * @return array
     *
     * The getSubscribedEvents() gives the core a list of events
     *     that the plugin wants to listen to. The key of each
     *     array section is the event that the plugin listens to
     *     and the value (in the form of an array) contains the
     *     callable (or function) as well as the priority. The
     *     higher the number the higher the priority.
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'onPluginsInitialized' => [
                ['onPluginsInitialized', 0]
            ],
            FlexRegisterEvent::class       => [['onRegisterFlex', 0]],
            // Fired by flex-objects for pages with `flex.router: photos|albums` in their header
            'flex.router.photos'           => [['onFlexRouterPhotos', 0]],
            'flex.router.albums'           => [['onFlexRouterAlbums', 0]],
            // Endpoints for the admin2 photo picker field
            'onApiRegisterRoutes'          => [['onApiRegisterRoutes', 0]],
        ];
    }

    /**
     * Register API routes used by admin-next/fields/photo-picker.js.
     */
    public function onApiRegisterRoutes(Event $event): void
    {
        $event['routes']->get('/photography/photos', [\Grav\Plugin\Photography\Api\PhotosApiController::class, 'index']);
    }

    /** Folder name of the hidden child page that renders a single photo. */
    protected const DETAIL_PAGE = 'photo';

    /** Folder name of the hidden child page that renders a single album. */
    protected const ALBUM_PAGE = 'album';

    /** @var \Grav\Framework\Flex\Interfaces\FlexObjectInterface|null */
    protected $photo;

    /** @var \Grav\Plugin\Photography\Flex\Types\Albums\AlbumsObject|null */
    protected $album;

    /** URL segment (photo key / album slug) of the routed detail page. */
    protected ?string $segment = null;

    /**
     * Route `/<listing page>/<key>` to the detail page of a published photo.
     * Unknown or unpublished keys fall through to Grav's 404.
     */
    public function onFlexRouterPhotos(Event $event): void
    {
        // flex-objects pre-fills the result with the listing page; clear it so that
        // anything not matched below ends in Grav's regular 404.
        $event['page'] = null;

        $key = trim((string)$event['path'], '/');
        $directory = $event['directory'];
        $parent = $event['parent'];
        if ($key === '' || str_contains($key, '/') || !$directory || !$parent) {
            return;
        }

        $photo = $directory->getObject($key);
        if (!$photo || !$photo->getProperty('published')) {
            return;
        }

        $page = $this->buildDetailPage($parent, self::DETAIL_PAGE, $key, (string)$photo->getProperty('title'));
        if (!$page) {
            return;
        }

        $this->photo = $photo;
        // after langswitcher (priority 0), see fixLangswitcherRoutes()
        $this->enable(['onTwigSiteVariables' => ['onTwigSiteVariables', -10]]);

        $event['page'] = $page;
    }

    /**
     * Route `/<listing page>/<slug>` to the detail page of a published album.
     * Unknown or unpublished slugs fall through to Grav's 404.
     */
    public function onFlexRouterAlbums(Event $event): void
    {
        $event['page'] = null;

        $slug = trim((string)$event['path'], '/');
        $directory = $event['directory'];
        $parent = $event['parent'];
        if ($slug === '' || str_contains($slug, '/') || !$directory || !$parent) {
            return;
        }

        $album = $directory->getCollection()->findBySlug($slug);
        if (!$album || !$album->getProperty('published')) {
            return;
        }

        $page = $this->buildDetailPage($parent, self::ALBUM_PAGE, $slug, (string)$album->getTranslated('title'));
        if (!$page) {
            return;
        }

        $this->album = $album;
        // after langswitcher (priority 0), see fixLangswitcherRoutes()
        $this->enable(['onTwigSiteVariables' => ['onTwigSiteVariables', -10]]);

        $event['page'] = $page;
    }

    /**
     * Clone the hidden child page `$child` of `$parent` into a routable page at `<parent>/<segment>`.
     */
    protected function buildDetailPage(PageInterface $parent, string $child, string $segment, string $title): ?PageInterface
    {
        $template = $this->grav['pages']->get($parent->path() . '/' . $child);
        if (!$template) {
            return null;
        }

        $this->segment = $segment;

        $page = clone $template;
        $page->routable(true);
        $page->route(rtrim($parent->route(), '/') . '/' . $segment);
        $page->title($title);
        $page->header()->title = $title;

        return $page;
    }

    /**
     * Expose the routed photo / album as `photo` / `album` in Twig.
     */
    public function onTwigSiteVariables(): void
    {
        if ($this->photo) {
            $this->grav['twig']->twig_vars['photo'] = $this->photo;
        }
        if ($this->album) {
            $this->grav['twig']->twig_vars['album'] = $this->album;
        }

        $this->fixLangswitcherRoutes();
    }

    /**
     * Langswitcher builds the other-language URLs from the page's folder, which for a routed
     * detail page is the hidden child (`.../album`, `.../photo`). Replace that last segment with
     * the real one; language prefix and translated slug of the listing page stay intact.
     */
    protected function fixLangswitcherRoutes(): void
    {
        $data = $this->grav['twig']->twig_vars['langswitcher'] ?? null;
        if (!$data instanceof \stdClass || $this->segment === null) {
            return;
        }

        foreach (['translated_routes', 'switcher_routes'] as $property) {
            if (!isset($data->{$property}) || !is_array($data->{$property})) {
                continue;
            }
            foreach ($data->{$property} as $lang => $url) {
                if (is_string($url) && $url !== '') {
                    $data->{$property}[$lang] = preg_replace('#/[^/]*$#', '/' . rawurlencode($this->segment), $url, 1);
                }
            }
        }
    }

    /**
     * Composer autoload
     *
     * @return ClassLoader
     */
    public function autoload(): ClassLoader
    {
        return require __DIR__ . '/vendor/autoload.php';
    }

    /**
     * Initialize the plugin
     */
    public function onPluginsInitialized(): void
    {
        // Don't proceed if we are in the admin plugin
        if ($this->isAdmin()) {
            return;
        }

        // Enable the main events we are interested in
        $this->enable([
            // Put your main events here
        ]);
    }

    public function onRegisterFlex($event): void
    {
        $flex = $event->flex;

        $flex->addDirectoryType(
            'photos',
            'blueprints://flex-objects/photos.yaml'
        );

        $flex->addDirectoryType(
            'albums',
            'blueprints://flex-objects/albums.yaml'
        );

    }

    /**
     * Add current directory to twig lookup paths.
     */
    public function onTwigTemplatePaths() : void
    {
        $this->grav['twig']->twig_paths[] = __DIR__ . '/templates';
    }
}
