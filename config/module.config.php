<?php
namespace ExpressExhibitImporter;
return [
 'controllers' => ['factories' => [Controller\IndexController::class => function ($services) {
     return new Controller\IndexController($services->get('Omeka\\Connection'), $services->get('Omeka\\ApiManager'), $services->get('Omeka\\HtmlPurifier'));
 }]],
 'router' => ['routes' => ['admin' => ['child_routes' => [
   'express-exhibit-importer' => ['type' => 'Literal', 'options' => ['route' => '/express-exhibit-importer', 'defaults' => ['controller' => Controller\IndexController::class, 'action' => 'index', '__NAMESPACE__' => '']]]
 ]]]],
 'navigation' => ['AdminModule' => [['label' => 'Express Exhibit Importer', 'route' => 'admin/express-exhibit-importer', 'resource' => Controller\IndexController::class, 'privilege' => 'index']]],
 'block_layouts' => ['invokables' => ['eeiMap' => Site\BlockLayout\InteractiveMap::class]],
 'view_manager' => ['template_path_stack' => [dirname(__DIR__) . '/view']],
];
