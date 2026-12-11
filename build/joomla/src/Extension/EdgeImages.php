<?php

declare(strict_types=1);

namespace Joomla\Plugin\System\EdgeImages\Extension;

defined('_JEXEC') or exit;

use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Uri\Uri;
use Joomla\Event\SubscriberInterface;
use YooEdge\CustomizerField;
use YooEdge\Log;
use YooEdge\OriginFallback;
use YOOtheme\Application;
use YOOtheme\Config;

use function YOOtheme\app;

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
final class EdgeImages extends CMSPlugin implements SubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return ['onAfterInitialise' => 'onAfterInitialise'];
    }

    public function onAfterInitialise(): void
    {
        require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

        // A /cdn-cgi/image/ request reached Joomla (needs URL rewriting on): Cloudflare is not
        // transforming. Serve the original instead of an error page.
        $target = OriginFallback::target((string) ($_SERVER['REQUEST_URI'] ?? ''));

        if ($target !== null && $this->getApplication()->isClient('site')) {
            Log::warn('origin_fallback', ['path' => $target, 'hint' => 'enable Image Transformations for this zone']);
            $this->getApplication()->setHeader('Cache-Control', 'no-store', true);
            $this->getApplication()->redirect($target, 302);
        }

        // YOOtheme Pro is not installed: stay inert.
        if (!class_exists(Application::class, false)) {
            return;
        }

        Application::getInstance()->load(dirname(__DIR__, 2) . '/modules/*/bootstrap.php');
        // Uri::root() is the site root also in the administrator, where the customizer runs.
        app(Config::class)->set(CustomizerField::SITE_URL_KEY, Uri::root());
    }
}
