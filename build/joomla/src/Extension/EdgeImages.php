<?php

declare(strict_types=1);

namespace Joomla\Plugin\System\EdgeImages\Extension;

defined('_JEXEC') or exit;

use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Uri\Uri;
use Joomla\Event\SubscriberInterface;
use Joomla\Http\HttpFactory;
use YooEdge\CustomizerField;
use YooEdge\Http;
use YooEdge\Mode;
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

        if ($this->getApplication()->isClient('site')) {
            foreach (Mode::testResponseHeaders($_SERVER) as $name => $value) {
                $this->getApplication()->setHeader($name, $value, true);
            }
        }

        if ($target !== null && $this->getApplication()->isClient('site')) {
            OriginFallback::log($target, $_SERVER);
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
        Http::useTransport([self::class, 'get']);
    }

    /**
     * Zone-check GET through Joomla's HTTP client: no redirects, short timeout.
     *
     * @return array{status: int, type: string, body: string, error: string}
     */
    public static function get(string $url, int $timeout): array
    {
        try {
            $response = (new HttpFactory())->getHttp(['follow_location' => false])->get(
                $url,
                ['Accept' => 'application/json', 'User-Agent' => Http::USER_AGENT],
                $timeout,
            );
        } catch (\Throwable $e) {
            return ['status' => 0, 'type' => '', 'body' => '', 'error' => $e->getMessage()];
        }

        return [
            'status' => $response->getStatusCode(),
            'type' => $response->getHeaderLine('Content-Type'),
            'body' => (string) $response->getBody(),
            'error' => '',
        ];
    }
}
