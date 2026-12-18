<?php
namespace ExpressExhibitImporter;
return [
 'controllers' => ['factories' => [Controller\IndexController::class => function ($services) {
     return new Controller\IndexController($services->get('Omeka\\Connection'), $services->get('Omeka\\ApiManager'), $services->get('Omeka\\HtmlPurifier'), $services->get('Omeka\\File\\Store'), $services->get('Omeka\\ModuleManager'));
 }]],
 'router' => ['routes' => ['admin' => ['child_routes' => [
   'express-exhibit-importer' => ['type' => 'Literal', 'options' => ['route' => '/express-exhibit-importer', 'defaults' => ['controller' => Controller\IndexController::class, 'action' => 'index', '__NAMESPACE__' => '']]]
 ]]]],
 'navigation' => ['AdminModule' => [['label' => 'Express Exhibit Importer', 'route' => 'admin/express-exhibit-importer', 'resource' => Controller\IndexController::class, 'privilege' => 'index']]],
 'view_manager' => ['template_path_stack' => [dirname(__DIR__) . '/view']],
];
