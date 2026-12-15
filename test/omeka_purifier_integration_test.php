<?php
namespace Laminas\EventManager {
    interface EventManagerAwareInterface {}
    trait EventManagerAwareTrait {
        private $events;
        public function getEventManager() { return $this->events ??= new \TestEventManager(); }
    }
}
namespace Laminas\ServiceManager { interface ServiceLocatorInterface {} }
namespace Laminas\View\Renderer {
    class PhpRenderer {
        public function plugin($name) { return null; }
        public function escapeHtml($value) { return htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
        public function partial($template,$vars) {
            extract($vars);
            ob_start();
            $path=$template==='common/block-layout/eei-map'
                ? __DIR__.'/../view/'.$template.'.phtml'
                : getenv('OMEKA_SOURCE_DIR').'/application/view/'.$template.'.phtml';
            include $path;
            return ob_get_clean();
        }
    }
}
namespace Omeka\Stdlib { class ErrorStore {
    public $errors=[];
    public function addError($key,$message) { $this->errors[$key][]=$message; }
} }
namespace Omeka\Site\BlockLayout {
    abstract class AbstractBlockLayout {}
    interface TemplateableBlockLayoutInterface {}
}
namespace Omeka\Api\Adapter {
    interface FulltextSearchableInterface {}
    trait SiteSlugTrait {}
    class AbstractEntityAdapter {
        public $services;
        public function getAdapter($name) { return $this->services->itemAdapter; }
        public function getServiceLocator() { return $this->services; }
    }
}
namespace Omeka\Api\Representation {
    class AbstractRepresentation {
        protected $services;
        public function setServiceLocator($services) { $this->services=$services; }
    }
    class SitePageBlockRepresentation {
        private $block;
        public function __construct($block) { $this->block=$block; }
        public function id() { return 123; }
        public function dataValue($name,$default=null) { return $this->block->getData()[$name]??$default; }
        public function data() { return $this->block->getData(); }
        public function attachments() { return array_map(fn($attachment)=>new \TestMapAttachment($attachment),$this->block->getAttachments()->toArray()); }
        public function page() { return new class { public function site() { return new class { public function slug() { return 'synthetic'; } }; } }; }
    }
}
namespace Omeka\Entity {
    class SitePageBlock {
        private $data;
        private $attachments;
        public function __construct($data=[]) { $this->data=$data; $this->attachments=new \TestCollection(); }
        public function getData() { return $this->data; }
        public function setData($data) { $this->data=$data; }
        public function getAttachments() { return $this->attachments; }
    }
    class SiteBlockAttachment {
        private $caption;
        private $item;
        private $media;
        public function setBlock($block) {}
        public function setItem($item) { $this->item=$item; }
        public function setMedia($media) { $this->media=$media; }
        public function setCaption($caption) { $this->caption=$caption; }
        public function setPosition($position) {}
        public function getCaption() { return $this->caption; }
        public function getItem() { return $this->item; }
        public function getMedia() { return $this->media; }
    }
}
namespace {
class TestEventManager {
    public function prepareArgs($args) { return $args; }
    public function trigger($event,$target,$args) {}
}
class TestCollection {
    public $values=[];
    public function toArray() { return $this->values; }
    public function add($value) { $this->values[]=$value; }
    public function remove($key) { unset($this->values[$key]); }
}
class TestServices implements \Laminas\ServiceManager\ServiceLocatorInterface {
    public $purifier;
    public $itemAdapter;
    public function __construct($purifier) {
        $this->purifier=$purifier;
        $this->itemAdapter=new class {
            public function findEntity($id) {
                return new class {
                    public function getMedia() {
                        return new class { public function get($id) { return null; } };
                    }
                };
            }
        };
    }
    public function get($name) {
        if ($name!=='Omeka\HtmlPurifier') throw new \RuntimeException('Unexpected service '.$name);
        return $this->purifier;
    }
}
class TestRenderedAttachment {
    private $representation;
    public function __construct($representation) { $this->representation=$representation; }
    public function item() { return new class { public function primaryMedia() { return null; } }; }
    public function media() { return null; }
    public function caption() { return $this->representation->caption(); }
}
class TestMapAttachment {
    private $attachment;
    public function __construct($attachment) { $this->attachment=$attachment; }
    public function item() { return $this->attachment->getItem(); }
    public function media() { return $this->attachment->getMedia(); }
    public function caption() { return $this->attachment->getCaption(); }
}

$omeka=getenv('OMEKA_SOURCE_DIR');
$htmlPurifier=getenv('HTMLPURIFIER_SOURCE_DIR');
if (!$omeka || !$htmlPurifier) {
    echo "Omeka core integration tests skipped: set OMEKA_SOURCE_DIR and HTMLPURIFIER_SOURCE_DIR.\n";
    return;
}
require $htmlPurifier.'/library/HTMLPurifier.auto.php';
require $omeka.'/application/src/Stdlib/HtmlPurifier.php';
require $omeka.'/application/src/Site/BlockLayout/Html.php';
require $omeka.'/application/src/Api/Adapter/SitePageAdapter.php';
require $omeka.'/application/src/Api/Representation/SiteBlockAttachmentRepresentation.php';
require __DIR__.'/../src/Site/BlockLayout/InteractiveMap.php';
require __DIR__.'/caption_content_test.php';

$purifier=new \Omeka\Stdlib\HtmlPurifier(true);
captionCheck(!str_contains($purifier->purify('<p id="eei-test">reference</p>'),'id='),'Omeka default purifier removes IDs');
[$controller,$preview]=captionPreview($fixture,$purifier);
$plan=captionPlan($controller,$preview);
$htmlBlocks=array_values(array_filter($plan['blocks'],fn($block)=>$block['o:layout']==='html'));
$mediaBlocks=array_values(array_filter($plan['blocks'],fn($block)=>$block['o:layout']==='media'));
$layout=new \Omeka\Site\BlockLayout\Html($purifier);
$entity=new \Omeka\Entity\SitePageBlock($htmlBlocks[0]['o:data']);
$layout->onHydrate($entity,new \Omeka\Stdlib\ErrorStore());
$renderer=new \Laminas\View\Renderer\PhpRenderer();
$rendered=$layout->render($renderer,new \Omeka\Api\Representation\SitePageBlockRepresentation($entity));
captionCheck(str_contains($rendered,'Footnote with <strong>emphasis</strong>'),'Omeka HTML block hydration and rendering retain reference content');
$services=new TestServices($purifier);
$adapter=new \Omeka\Api\Adapter\SitePageAdapter();
$adapter->services=$services;
$mediaEntity=new \Omeka\Entity\SitePageBlock();
$hydrate=new \ReflectionMethod($adapter,'hydrateAttachments');
captionCheck($hydrate->invoke($adapter,$mediaBlocks[0]['o:attachment'],$mediaEntity,new \Omeka\Stdlib\ErrorStore()),'Omeka page adapter hydrates attachments');
$representation=new \Omeka\Api\Representation\SiteBlockAttachmentRepresentation($mediaEntity->getAttachments()->values[0],$services);
$caption=$representation->caption();
captionCheck(str_contains($caption,'href="https://example.omeka.net/exhibits/show/synthetic/page#note-1"') && str_contains($caption,'reference on original page'),'Omeka attachment hydration and representation retain fallback links');
$mediaRendered=$renderer->partial('common/block-layout/file',[
    'classes'=>[],'attachments'=>[new TestRenderedAttachment($representation)],'mediaDisplay'=>'',
    'showTitleOption'=>'no_title',
]);
captionCheck(str_contains($mediaRendered,$caption),'Omeka media block template renders the hydrated caption');
$mapItem=new class {
    public $media;
    public function getId() { return 700; }
    public function id() { return 700; }
    public function siteUrl($slug) { return '/s/'.$slug.'/item/700'; }
    public function getMedia() { return new class($this->media) {
        private $media;
        public function __construct($media) { $this->media=$media; }
        public function get($id) { return $id===501?$this->media:null; }
    }; }
};
$mapItem->media=new class($mapItem) {
    private $item;
    public function __construct($item) { $this->item=$item; }
    public function getItem() { return $this->item; }
    public function item() { return $this->item; }
    public function thumbnailUrl($type) { return '/local/square/501.jpg'; }
    public function hasThumbnails() { return true; }
    public function mediaType() { return 'image/jpeg'; }
    public function id() { return 501; }
};
$services->itemAdapter=new class($mapItem) {
    private $item;
    public function __construct($item) { $this->item=$item; }
    public function findEntity($id) { return $this->item; }
};
$mapEntity=new \Omeka\Entity\SitePageBlock(['markers'=>[['title'=>'Synthetic <title>','latitude'=>40.0,'longitude'=>-120.0,'alt'=>'Synthetic image']]]);
$mapAttachment=[['o:item'=>['o:id'=>700],'o:media'=>['o:id'=>501],'o:caption'=>'<p>Safe caption<script>alert(1)</script></p>']];
captionCheck($hydrate->invoke($adapter,$mapAttachment,$mapEntity,new \Omeka\Stdlib\ErrorStore()),'Omeka hydrates map attachments');
$mapLayout=new \ExpressExhibitImporter\Site\BlockLayout\InteractiveMap();
$mapErrors=new \Omeka\Stdlib\ErrorStore();
$mapLayout->onHydrate($mapEntity,$mapErrors);
captionCheck(!$mapErrors->errors,'valid imported map data and attachment are accepted');
$mapRendered=$mapLayout->render($renderer,new \Omeka\Api\Representation\SitePageBlockRepresentation($mapEntity));
captionCheck(str_contains($mapRendered,'/s/synthetic/item/700') && str_contains($mapRendered,'/local/square/501.jpg') && str_contains($mapRendered,'Synthetic &lt;title&gt;') && str_contains($mapRendered,'<p>Safe caption</p>') && !str_contains($mapRendered,'<script>'),'map renders local links, thumbnail and purified caption without executing marker HTML');
$mapEntity->getAttachments()->values[0]->setMedia(null);
$mapErrors=new \Omeka\Stdlib\ErrorStore();
$mapLayout->onHydrate($mapEntity,$mapErrors);
captionCheck(!empty($mapErrors->errors),'map hydration blocks a missing owned media attachment');
$enabledPurifier=new \Omeka\Stdlib\HtmlPurifier(true);
$enabledPurifier->getConfig()->set('Attr.EnableID',true);
[$controller,$preview]=captionPreview($fixture,$enabledPurifier);
$enabledPlan=captionPlan($controller,$preview);
$enabledCaption=$enabledPlan['blocks'][1]['o:attachment'][0]['o:caption'];
captionCheck(str_contains($enabledCaption,'href="#eei-') && !str_contains($enabledCaption,'reference on original page'),'internal references remain local when the existing purifier permits IDs');
echo "Omeka 4.1.1 core purifier integration tests passed (isolated service stubs; no database).\n";
}
