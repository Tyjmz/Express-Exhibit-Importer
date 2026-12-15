<?php
namespace ExpressExhibitImporter\Site\BlockLayout;

use Laminas\View\Renderer\PhpRenderer;
use Omeka\Api\Representation\SitePageBlockRepresentation;
use Omeka\Api\Representation\SitePageRepresentation;
use Omeka\Api\Representation\SiteRepresentation;
use Omeka\Entity\SitePageBlock;
use Omeka\Site\BlockLayout\AbstractBlockLayout;
use Omeka\Stdlib\ErrorStore;

class InteractiveMap extends AbstractBlockLayout
{
    public function getLabel()
    {
        return 'Imported interactive map';
    }

    public function prepareRender(PhpRenderer $view)
    {
        $view->headLink()->appendStylesheet($view->assetUrl('vendor/leaflet/leaflet.css','ExpressExhibitImporter'));
        $view->headLink()->appendStylesheet($view->assetUrl('css/interactive-map.css','ExpressExhibitImporter'));
        $view->headScript()->appendFile($view->assetUrl('vendor/leaflet/leaflet.js','ExpressExhibitImporter'));
        $view->headScript()->appendFile($view->assetUrl('js/interactive-map.js','ExpressExhibitImporter'));
    }

    public function onHydrate(SitePageBlock $block, ErrorStore $errors)
    {
        $data=$block->getData();
        $markers=$data['markers']??null;
        $attachments=array_values($block->getAttachments()->toArray());
        if (!is_array($markers) || !$markers || count($markers)>100 || array_keys($markers)!==range(0,count($markers)-1)
            || count($markers)!==count($attachments) || array_keys($data)!==['markers']) {
            $errors->addError('o:data','Invalid imported map marker data.');
            return;
        }
        foreach ($markers as $index=>$marker) {
            if (!self::validMarker($marker)) {
                $errors->addError('o:data','Invalid imported map marker.');
                return;
            }
            $attachment=$attachments[$index];
            if (!$attachment || !$attachment->getItem() || !$attachment->getMedia()
                || $attachment->getMedia()->getItem()->getId()!==$attachment->getItem()->getId()) {
                $errors->addError('o:attachment','Each map marker must retain its associated item and media.');
                return;
            }
        }
    }

    private static function validMarker($marker): bool
    {
        if (!is_array($marker) || count($marker)!==4 || array_diff(array_keys($marker),['title','latitude','longitude','alt'])
            || !isset($marker['title'],$marker['latitude'],$marker['longitude'],$marker['alt'])
            || !is_string($marker['title']) || $marker['title']==='' || strlen($marker['title'])>500
            || !is_string($marker['alt']) || strlen($marker['alt'])>2000) return false;
        foreach (['latitude'=>85.05112878,'longitude'=>180] as $key=>$limit) {
            $value=$marker[$key];
            if ((!is_int($value) && !is_float($value)) || !is_finite((float)$value) || abs($value)>$limit) return false;
        }
        return true;
    }

    public function form(PhpRenderer $view, SiteRepresentation $site, SitePageRepresentation $page=null, SitePageBlockRepresentation $block=null)
    {
        if (!$block) return '<p>Import a map using Express Exhibit Importer.</p>';
        $escape=fn($value)=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $html='<p>Imported map markers cannot be edited here. Their existing data and associations will be retained.</p>';
        $html.='<input type="hidden" name="o:block[__blockIndex__][o:data]" value="'.$escape(json_encode($block->data(),JSON_THROW_ON_ERROR)).'">';
        foreach ($block->attachments() as $index=>$attachment) {
            $item=$attachment->item(); $media=$attachment->media();
            $prefix='o:block[__blockIndex__][o:attachment]['.$index.']';
            $html.='<input type="hidden" name="'.$prefix.'[o:item][o:id]" value="'.$escape($item?$item->id():'').'">';
            $html.='<input type="hidden" name="'.$prefix.'[o:media][o:id]" value="'.$escape($media?$media->id():'').'">';
            $html.='<input type="hidden" name="'.$prefix.'[o:caption]" value="'.$escape($attachment->caption()).'">';
        }
        return $html;
    }

    public function render(PhpRenderer $view, SitePageBlockRepresentation $block)
    {
        $markers=$block->dataValue('markers',[]);
        $attachments=$block->attachments();
        if (!is_array($markers) || count($markers)!==count($attachments) || count($markers)>100) {
            return '<p>Map locations are unavailable because map data is invalid.</p>';
        }
        foreach ($markers as $marker) if (!self::validMarker($marker)) return '<p>Map locations are unavailable because map data is invalid.</p>';
        return $view->partial('common/block-layout/eei-map',['block'=>$block,'markers'=>$markers,'attachments'=>$attachments]);
    }
}
