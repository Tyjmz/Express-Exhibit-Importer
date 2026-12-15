<?php
namespace ExpressExhibitImporter;
use Omeka\Module\AbstractModule;
use Laminas\Mvc\MvcEvent;
require_once __DIR__ . '/src/Controller/IndexController.php';
require_once __DIR__ . '/src/Site/BlockLayout/InteractiveMap.php';
class Module extends AbstractModule
{
    public function getConfig() { return include __DIR__ . '/config/module.config.php'; }
    public function onBootstrap(MvcEvent $event)
    {
        parent::onBootstrap($event);
        $acl = $event->getApplication()->getServiceManager()->get('Omeka\\Acl');
        $acl->allow('global_admin', Controller\IndexController::class);
    }
}
