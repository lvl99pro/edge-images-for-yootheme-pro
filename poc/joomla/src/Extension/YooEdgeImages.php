<?php

declare(strict_types=1);

namespace Joomla\Plugin\System\YooEdgeImages\Extension;

defined('_JEXEC') or die;

use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\Priority;
use Joomla\Event\SubscriberInterface;

use function YOOtheme\app;

/**
 * Joomla adapter. YOOtheme boots at onAfterInitialise (Priority::HIGH); the shared
 * module (lib/ + bootstrap.php, identical to the WordPress plugin) loads right after.
 */
final class YooEdgeImages extends CMSPlugin implements SubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return ['onAfterInitialise' => ['onAfterInitialise', Priority::NORMAL]];
    }

    public function onAfterInitialise(): void
    {
        if (!function_exists('YOOtheme\app')) {
            return;
        }

        $root = dirname(__DIR__, 2);
        require_once $root . '/lib/TransformUrl.php';
        require_once $root . '/lib/ResolveListener.php';
        app()->load($root . '/bootstrap.php');
    }
}
