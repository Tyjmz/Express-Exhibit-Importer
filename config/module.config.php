<?php
namespace ExpressExhibitImporter;
return [
 'controllers' => ['factories' => [Controller\IndexController::class => function ($services) {
     require_once dirname(__DIR__) . '/test/runtime/RuntimeController.php';
     $config = \ExpressExhibitImporter\RuntimeTest\loadLocalConfig($_SERVER, getenv('EEI_RUNTIME_TEST_CONFIG'));
     $api = new \ExpressExhibitImporter\RuntimeTest\RuntimeApi($services->get('Omeka\\ApiManager'));
     $controller = new \ExpressExhibitImporter\RuntimeTest\RuntimeController(
         $services->get('Omeka\\Connection'), $api, $services->get('Omeka\\HtmlPurifier'), $config
     );
     $api->setController($controller);
     return $controller;
 }]],
 'router' => ['routes' => ['admin' => ['child_routes' => [
   'express-exhibit-importer' => ['type' => 'Literal', 'options' => ['route' => '/express-exhibit-importer', 'defaults' => ['controller' => Controller\IndexController::class, 'action' => 'index', '__NAMESPACE__' => '']]]
 ]]]],
 'navigation' => ['AdminModule' => [['label' => 'Express Exhibit Importer', 'route' => 'admin/express-exhibit-importer', 'resource' => Controller\IndexController::class, 'privilege' => 'index']]],
 'view_manager' => ['template_path_stack' => [dirname(__DIR__) . '/view']],
];
