<?php
namespace ExpressExhibitImporter\Controller;
use Laminas\Mvc\Controller\AbstractActionController;
use Laminas\View\Model\ViewModel;
class IndexController extends AbstractActionController
{
    private $db;
    private $api;
    public function __construct($db, $api) { $this->db = $db; $this->api = $api; }
    public function indexAction()
    {
        $source = trim((string)$this->params()->fromQuery('source', 'https://rnp.omeka.net'));
        $remote = (string)$this->params()->fromQuery('remote_id', '308');
        $mode = $this->params()->fromQuery('mode', '');
         $siteId=0; $path=''; $batch = null; $batchCreated = []; $sites = []; $plan = null; $created = null; $token = '';
        $navPlan = null; $navSaved = false; $error = null; $matches = []; $exhibits = []; $notes = []; $preview = null;
        $reportedExhibitCount = null;
        try {
            if (!preg_match('~^https://([a-z0-9][a-z0-9-]*\.omeka\.net)/?$~iD', $source, $m)) {
                throw new \RuntimeException('Enter an HTTPS Omeka.net site root (no path or API key).');
            }
            $host = strtolower($m[1]); $source = 'https://' . $host;
            $session = new \Laminas\Session\Container('express_exhibit_importer');
            if (!$session->token) $session->token = bin2hex(random_bytes(32));
            $token = $session->token;
            if (in_array($mode,['navigation','navigation-save'],true)) {
                $path=$this->validExhibit((string)$this->params()->fromQuery('exhibit',''));
                $save=$mode==='navigation-save';
                $siteId=(int)($save?$this->params()->fromPost('site_id'):$this->params()->fromQuery('site_id',0));
                foreach ($this->api->search('sites')->getContent() as $site) if (!$site->isPublic()) $sites[]=$site;
                if ($siteId) {
                    $site=$this->api->read('sites',$siteId)->getContent();
                    if ($site->isPublic()) throw new \RuntimeException('Only private sites allowed.');
                    $navPlan=$this->navigationPlan($host,$path,$source,$siteId);
                    if ($save) {
                        if (!$this->getRequest()->isPost() || !hash_equals($token,(string)$this->params()->fromPost('token','')) || $this->params()->fromPost('confirm')!=='yes' || !hash_equals($navPlan['fingerprint'],(string)$this->params()->fromPost('fingerprint',''))) throw new \RuntimeException('Confirmation invalid or navigation changed. Preview again.');
                        if ($navPlan['changed']) $this->api->update('sites',$siteId,['o:navigation'=>$navPlan['navigation']],[],['isPartial'=>true]);
                        $navSaved=true; unset($session->token);
                    }
                }
            } elseif (in_array($mode,['batch','batch-create'],true)) {
                $path=$this->validExhibit((string)$this->params()->fromQuery('exhibit',''));
                if (!preg_match('~^/exhibits/show/[^/]+$~D',$path)) throw new \RuntimeException('Select an exhibition root.');
                $siteId=(int)($mode==='batch-create'?$this->params()->fromPost('site_id'):$this->params()->fromQuery('site_id',0));
                foreach ($this->api->search('sites')->getContent() as $site) if (!$site->isPublic()) $sites[]=$site;
                if ($siteId) {
                    $site=$this->api->read('sites',$siteId)->getContent();
                    if ($site->isPublic()) throw new \RuntimeException('Only private sites allowed.');
                    if ($mode==='batch-create' && (!$this->getRequest()->isPost() || !hash_equals($token,(string)$this->params()->fromPost('token','')) || $this->params()->fromPost('confirm')!=='yes')) throw new \RuntimeException('Invalid confirmation.');
                    $batch=$this->batchPlan($host,$path,$source,$siteId);
                    if ($mode==='batch-create') {
                        if ($batch['blocked'] || !hash_equals($batch['fingerprint'],(string)$this->params()->fromPost('fingerprint',''))) throw new \RuntimeException('Preflight blocked or changed. Review again.');
                        if ($batch['requires_embed_review'] && $this->params()->fromPost('review_embeds')!=='yes') throw new \RuntimeException('Review and explicitly approve every external embed before creating pages.');
                        unset($session->token);
                        foreach ($batch['rows'] as $row) {
                            $p=$row['plan'];
                            if ($this->db->fetchOne('SELECT id FROM site_page WHERE site_id=? AND slug=?',[$siteId,$p['slug']])) throw new \RuntimeException('Page conflict during creation.');
                            $page=$this->api->create('site_pages',['o:site'=>['o:id'=>$siteId],'o:title'=>$row['title'],'o:slug'=>$p['slug'],'o:layout'=>'grid','o:layout_data'=>$p['layout_data'],'o:block'=>$p['blocks']])->getContent();
                            $batchCreated[]=['id'=>$page->id(),'title'=>$row['title']];
                        }
                    }
                }
            } elseif ($mode === 'create') {
                if (!$this->getRequest()->isPost() || !hash_equals($token, (string)$this->params()->fromPost('token',''))) throw new \RuntimeException('Invalid confirmation token. Return to preview.');
                if ($this->params()->fromPost('confirm') !== 'yes') throw new \RuntimeException('Confirm page creation first.');
                $path = (string)$this->params()->fromQuery('page','');
                $preview = $this->preview($host,$this->validPage($path),$source);
                $plan = $this->plan($preview);
                if ($plan['requires_embed_review'] && $this->params()->fromPost('review_embeds')!=='yes') throw new \RuntimeException('Review and explicitly approve every external embed before creating the page.');
                if (!hash_equals($plan['fingerprint'], (string)$this->params()->fromPost('fingerprint',''))) throw new \RuntimeException('Source or mapping changed. Preview again.');
                $site = $this->api->read('sites',(int)$this->params()->fromPost('site_id'))->getContent();
                if ($site->isPublic()) throw new \RuntimeException('Only private destination sites are allowed in this prototype.');
                $slug = $plan['slug'];
                if ($this->db->fetchOne('SELECT id FROM site_page WHERE site_id = ? AND slug = ?',[$site->id(),$slug])) throw new \RuntimeException('A page with this slug already exists. No page created.');
                $created = $this->api->create('site_pages',['o:site'=>['o:id'=>$site->id()],'o:title'=>$preview['title'],'o:slug'=>$slug,'o:layout'=>'grid','o:layout_data'=>$plan['layout_data'],'o:block'=>$plan['blocks']])->getContent();
                unset($session->token);
            } elseif ($mode === 'match') {
                if (!ctype_digit($remote) || (int)$remote < 1 || strlen($remote)>10) throw new \RuntimeException('Enter a positive original item ID.');
                $matches = $this->db->fetchAllAssociative('SELECT DISTINCT r.item_id FROM omekaimport_record r INNER JOIN item i ON i.id = r.item_id WHERE r.endpoint IN (?, ?) AND r.remote_type = ? AND r.remote_id = ?', [$source.'/api', $source.'/api/', 'item', (int)$remote]);
            } elseif ($mode === 'discover') {
                $discovery = $this->discoverExhibitions($host,$source);
                $exhibits = $discovery['exhibits'];
                $reportedExhibitCount = $discovery['reported_count'];
                $notes = array_merge($notes,$discovery['notes']);
                if ($reportedExhibitCount !== null && count($exhibits) < $reportedExhibitCount) {
                    $notes[]='Warning: discovery is incomplete. The source reports '.$reportedExhibitCount.' exhibitions, but '.count($exhibits).' were successfully discovered.';
                } elseif ($discovery['network_error']) {
                    $notes[]='Warning: discovery encountered a network or directory error; the displayed count may be incomplete.';
                } elseif (!$exhibits) {
                    $notes[]='No exhibit links detected. The directory may use a different layout.';
                }
             } elseif ($mode === 'preview') {
                $path = (string)$this->params()->fromQuery('page','');
                if (!preg_match('~^/exhibits/show/[a-zA-Z0-9_%.-]+(?:/[a-zA-Z0-9_%.-]+)*/?$~D',$path) || preg_match('~(?:^|/)(?:\.|\.\.)(?:/|$)~',$path)) throw new \RuntimeException('Invalid exhibit page path.');
                $preview = $this->preview($host,$path,$source);
                try {
                    $plan = $this->plan($preview);
                    foreach ($this->api->search('sites')->getContent() as $site) if (!$site->isPublic()) $sites[] = $site;
                } catch (\Throwable $e) { $notes[] = 'Creation unavailable: '.$e->getMessage(); }
            } elseif ($mode === 'pages') {
                $path = (string)$this->params()->fromQuery('exhibit','');
                if (!preg_match('~^/exhibits/show/[a-zA-Z0-9_%.-]+$~D',$path)) throw new \RuntimeException('Invalid exhibit path.');
                $doc=$this->document($host,$path,$resolvedPath);
                $pages=$this->exhibitionPages($doc,$host,$path,$resolvedPath,false);
                foreach ($pages as $p=>$label) $exhibits[]=['title'=>$label,'url'=>$source.$p];
                $notes[]='Page links are candidates in document order; hierarchy and completeness are not yet verified.';
            }
        } catch (\Throwable $e) { $error = $e instanceof \Doctrine\DBAL\Exception ? 'Mapping lookup failed. Verify Classic Importer is installed and its tables exist.' : $e->getMessage(); }
        $view=new ViewModel(compact('source','remote','mode','error','matches','exhibits','reportedExhibitCount','notes','preview','sites','plan','created','token','batch','batchCreated','siteId','path','navPlan','navSaved'));
        $view->setTemplate('express-exhibit-importer/admin/index/index'); return $view;
    }
    public function discoverExhibitions($host,$source,$fetchDocument=null)
    {
        $queue=['/exhibits/browse']; $seen=[]; $found=[]; $reportedCount=null; $notes=[]; $networkError=false;
        while ($queue && count($seen)<20) {
            $path=array_shift($queue);
            if (isset($seen[$path])) continue;
            $seen[$path]=true;
            try {
                $resolvedPath=$path;
                $doc=$fetchDocument ? $fetchDocument($host,$path) : $this->document($host,$path,$resolvedPath);
            } catch (\Throwable $e) {
                $networkError=true;
                $notes[]='Directory request failed for '.$path.': '.$e->getMessage();
                if ($path === '/exhibits/browse' && !in_array('/exhibits',$queue,true) && !isset($seen['/exhibits'])) $queue[]='/exhibits';
                continue;
            }
            if ($reportedCount===null) $reportedCount=self::extractSourceReportedCount($doc);
            foreach (self::extractExhibitionLinks($doc,$host,$resolvedPath) as $exhibit) {
                if (count($found)>=100) break;
                $found[$exhibit['path']]=$exhibit['title'];
            }
            foreach (self::extractDirectoryPageLinks($doc,$host,$resolvedPath) as $page) {
                if (!isset($seen[$page]) && !in_array($page,$queue,true)) $queue[]=$page;
            }
        }
        if (count($seen)>=20 && $queue) $notes[]='Directory scan capped at 20 pages.';
        if (count($found)>=100) $notes[]='Results capped at 100 exhibitions.';
        $exhibits=[];
        foreach ($found as $exhibitPath=>$title) {
            $exhibits[]=['title'=>$title,'url'=>$source.$exhibitPath];
        }
        return ['exhibits'=>$exhibits,'reported_count'=>$reportedCount,'notes'=>$notes,'network_error'=>$networkError];
    }
    public static function normalizeExhibitPath($href,$host,$basePath='/exhibits/browse')
    {
        $href=trim((string)$href);
        if ($href==='') return null;
        if (preg_match('~[\x00-\x20\\\\]~',$href)) return null;
        $parts=parse_url($href);
        if ($parts===false || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) return null;
        if (isset($parts['host'])) {
            if (strtolower($parts['host'])!==strtolower($host) || (($parts['scheme']??'') !== '' && strtolower($parts['scheme'])!=='https')) return null;
        } elseif (isset($parts['scheme'])) {
            return null;
        }
        $path=$parts['path']??'';
        if ($path==='') return null;
        if ($path[0] !== '/') {
            $basePath=parse_url($basePath,PHP_URL_PATH) ?: '/';
            $baseDir=rtrim(str_replace('\\','/',substr($basePath,-1)==='/' ? $basePath : dirname($basePath)),'/');
            $path=($baseDir==='/'?'':''.$baseDir.'/').$path;
        }
        $path=preg_replace('~/+~','/',$path);
        $segments=[];
        foreach (explode('/',trim($path,'/')) as $segment) {
            if ($segment==='') continue;
            if ($segment==='.' ) continue;
            if ($segment==='..') { array_pop($segments); continue; }
            $segments[]=$segment;
        }
        $path='/'.implode('/',$segments);
        if (isset($parts['query']) && $parts['query']!=='' ) $path.='?'.$parts['query'];
        return $path;
    }
    public static function extractExhibitionLinks(\DOMDocument $doc,$host,$basePath='/exhibits/browse')
    {
        $found=[];
        foreach ($doc->getElementsByTagName('a') as $anchor) {
            $href=$anchor->getAttribute('href');
            $path=self::normalizeExhibitPath($href,$host,$basePath);
            if ($path===null) continue;
            $path=parse_url($path,PHP_URL_PATH) ?: '';
            if (!preg_match('~^/exhibits/show/[A-Za-z0-9_%.-]+/?$~D',$path)) continue;
            $path=rtrim($path,'/');
            if (preg_match('~(?:^|/)(?:\.{1,2})(?:/|$)~',$path)) continue;
            $title=trim(preg_replace('/\s+/u',' ',trim($anchor->textContent)));
            if ($title==='') continue;
            if (!isset($found[$path])) $found[$path]=$title;
        }
        $results=[];
        foreach ($found as $path=>$title) $results[]=['path'=>$path,'title'=>$title];
        return $results;
    }
    public static function extractDirectoryPageLinks(\DOMDocument $doc,$host,$basePath='/exhibits/browse')
    {
        $pages=[];
        foreach ($doc->getElementsByTagName('a') as $anchor) {
            $href=$anchor->getAttribute('href');
            $path=self::normalizeExhibitPath($href,$host,$basePath);
            if ($path===null) continue;
            $parts=parse_url($path);
            $directoryPath=$parts['path']??'';
            $query=$parts['query']??'';
            if (!preg_match('~^/exhibits(?:/browse)?/?$~D',$directoryPath)) continue;
            parse_str($query,$params);
            if (!isset($params['page']) || !is_string($params['page']) && !is_int($params['page'])) continue;
            if (!preg_match('/^[1-9][0-9]*$/D',(string)$params['page'])) continue;
            $normalized=$directoryPath.'?page='.(int)$params['page'];
            if (!in_array($normalized,$pages,true)) $pages[]=$normalized;
        }
        return $pages;
    }
    public static function extractSourceReportedCount(\DOMDocument $doc)
    {
        $body=$doc->getElementsByTagName('body')->item(0);
        $text=$body ? ' '.$body->textContent.' ' : ' ';
        $text=preg_replace('/\s+/u',' ',trim($text));
        $patterns=[
            '~\b([0-9]{1,4})\s+(?:exhibitions?|exhibits)\b~iu',
            '~\b(?:exhibitions?|exhibits)\s*\(?\s*([0-9]{1,4})\s*\)?\b~iu',
            '~\b(?:of|total)\s+([0-9]{1,4})(?:\s+(?:exhibitions?|exhibits))?\b~iu',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern,$text,$match)) {
                $count=(int)$match[1];
                if ($count>0 && $count<=100000) return $count;
            }
        }
        return null;
    }
    private function navigationPlan($host,$path,$source,$siteId)
    {
        $doc=$this->document($host,$path,$resolvedPath); $first=rtrim($resolvedPath,'/');
        $paths=$this->exhibitionPages($doc,$host,$path,$resolvedPath,true);
        if (count($paths)<($first===$path?2:1) || count($paths)>12) throw new \RuntimeException('Navigation requires up to 12 discovered pages, including at least one content page.');
        $rows=[]; $nodes=[];
        foreach (array_keys($paths) as $p) {
            $slug='eei-'.substr(strtolower(preg_replace('~[^a-zA-Z0-9-]+~','-',str_replace('/','-',substr($p,strlen('/exhibits/show/'))))),0,80).'-'.substr(hash('sha256',$source.$p),0,10);
            $row=$this->db->fetchAssociative('SELECT id,title,is_public FROM site_page WHERE site_id=? AND slug=?',[$siteId,$slug]);
            if (!$row) throw new \RuntimeException('Missing batch-imported page: '.$slug);
            $rows[]=$row; $nodes[]=['type'=>'page','data'=>['id'=>(int)$row['id'],'is_public'=>(int)$row['is_public'],'label'=>''],'links'=>[]];
        }
        $root=array_shift($nodes); $root['links']=$nodes;
        $raw=$this->db->fetchOne('SELECT navigation FROM site WHERE id=?',[$siteId]);
        $nav=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
        if (!is_array($nav)) throw new \RuntimeException('Invalid existing navigation.');
        $ids=array_map(fn($r)=>(int)$r['id'],$rows);
        $result=self::mergeNavigation($nav,$root,$ids);
        return ['rows'=>$rows,'navigation'=>$result,'changed'=>$result!==$nav,'fingerprint'=>hash('sha256',json_encode([$siteId,$nav,$rows,$result],JSON_THROW_ON_ERROR))];
    }
    public static function mergeNavigation(array $nav,array $root,array $ids): array
    {
        $hits=[]; $walk=function($links) use (&$walk,&$hits,$ids) {
            foreach ($links as $node) {
                if (($node['type']??null)==='page' && in_array((int)($node['data']['id']??0),$ids,true)) $hits[]=(int)$node['data']['id'];
                $walk($node['links']??[]);
            }
        }; $walk($nav);
        if (!$hits) { $nav[]=$root; return $nav; }
        // Preserve customized labels and unrelated children; never rearrange existing links.
        foreach ($nav as $node) {
            if (($node['type']??null)!=='page' || (int)($node['data']['id']??0)!==$ids[0]) continue;
            $children=[]; foreach ($node['links']??[] as $child) if (($child['type']??null)==='page' && in_array((int)($child['data']['id']??0),$ids,true)) $children[]=(int)$child['data']['id'];
            if ($children===array_slice($ids,1) && count($hits)===count($ids)) return $nav;
        }
        throw new \RuntimeException('Existing exhibition links conflict with proposed hierarchy. Review navigation manually; nothing changed.');
    }
    private function batchPlan($host,$path,$source,$siteId)
    {
        $doc=$this->document($host,$path,$resolvedPath); $first=rtrim($resolvedPath,'/');
        $paths=$this->exhibitionPages($doc,$host,$path,$resolvedPath,true);
        if (count($paths)<($first===$path?2:1) || count($paths)>12) throw new \RuntimeException('Batch requires up to 12 discovered pages, including at least one content page.');
        $rows=[]; $blocked=false; $slugs=[]; $requiresEmbedReview=false;
        foreach (array_keys($paths) as $p) {
            $row=['title'=>$p,'url'=>$source.$p,'plan'=>null,'error'=>null];
            try {
                $preview=$this->preview($host,$p===$path?$this->validExhibit($p):$this->validPage($p),$source); $row['title']=$preview['title'];
                $row['embeds']=$preview['embeds'];
                if (rtrim(parse_url($preview['resolved_url'],PHP_URL_PATH),'/')!==$p) throw new \RuntimeException('Page redirects to another candidate path; review the source before importing.');
                if ($p===$path) {
                    $xp=new \DOMXPath($doc); $root=$xp->query('//*[@id="content"]')->item(0);
                    if (!$root || !$preview['title']) throw new \RuntimeException('Landing content not found.');
                    $html='';
                    foreach ($xp->query('.//p',$root) as $n) {
                        if ($xp->query('ancestor::nav',$n)->length) continue;
                        $html.=$this->safeText($n);
                    }
                    $landingHasText=trim(strip_tags($html))!=='';
                    $landingEmbeds=[];
                    foreach ($xp->query('.//iframe',$root) as $iframe) {
                        $embed=self::describeEmbed($iframe);
                        $landingEmbeds[]=$embed;
                        $html.=$this->safeText($this->iframeFallback($iframe));
                    }
                    if (!trim(strip_tags($html))) throw new \RuntimeException('Landing narrative not found.');
                    $grid=['grid_columns'=>'12','template_name'=>'','grid_column_gap'=>'10','grid_row_gap'=>'10'];
                    $plan=['layout_data'=>$grid,'blocks'=>[$this->gridBlock(['o:layout'=>'pageTitle','o:data'=>[]],12),$this->gridBlock(['o:layout'=>'html','o:data'=>['html'=>$html]],12)],'warnings'=>['Landing preview extracts paragraphs only; check credits and other content.']];
                    if ($landingEmbeds) {
                        $plan['requires_embed_review']=true;
                        foreach ($landingEmbeds as $embed) $plan['warnings'][]=$embed['valid']?'External TimelineJS content is represented by a reviewed, accessible link; native iframe rendering is not supported by this importer.':'Unsupported external embed detected; its interactive content was not imported.';
                        $plan['warnings'][]='Administrator review and explicit approval are required before creating a page containing external embed fallbacks.';
                    } else $plan['requires_embed_review']=false;
                    if (!$landingHasText && $landingEmbeds && !count(array_filter($landingEmbeds,fn($embed)=>$embed['valid']))) throw new \RuntimeException('No importable substantive content remains; unsupported or empty source content cannot create a title-only page.');
                } else $plan=$this->plan($preview);
                $requiresEmbedReview=$requiresEmbedReview || !empty($plan['requires_embed_review']);
                $plan['slug']='eei-'.substr(strtolower(preg_replace('~[^a-zA-Z0-9-]+~','-',str_replace('/','-',substr($p,strlen('/exhibits/show/'))))),0,80).'-'.substr(hash('sha256',$source.$p),0,10);
                if (isset($slugs[$plan['slug']]) || $this->db->fetchOne('SELECT id FROM site_page WHERE site_id=? AND slug=?',[$siteId,$plan['slug']])) throw new \RuntimeException('Destination slug already exists.');
                $slugs[$plan['slug']]=true; $row['plan']=$plan;
            } catch (\Throwable $e) { $row['error']=$e->getMessage(); $blocked=true; }
            $rows[]=$row;
        }
        return ['rows'=>$rows,'blocked'=>$blocked,'requires_embed_review'=>$requiresEmbedReview,'fingerprint'=>hash('sha256',json_encode([$siteId,$rows],JSON_THROW_ON_ERROR))];
    }
    private function exhibitionPages($doc,$host,$path,$resolvedPath,$includeRoot)
    {
        $first=rtrim($resolvedPath,'/'); $pages=[];
        if ($includeRoot || $first!==$path) {
            $pages[$first]=trim((new \DOMXPath($doc))->query('//h1')->item(0)?->textContent ?? '') ?: basename($first);
        }
        foreach ($doc->getElementsByTagName('a') as $a) {
            $p=$this->path($a->getAttribute('href'),$host,$resolvedPath);
            if ($p && str_starts_with($p,$path.'/') && !str_contains($p,'?') && !str_contains($p,'#') && !$this->itemId($p,$host) && trim($a->textContent)!=='') {
                $p=rtrim($p,'/'); if (!isset($pages[$p])) $pages[$p]=trim($a->textContent);
            }
        }
        return $pages;
    }
    private function preview($host,$path,$source)
    {
        $doc = $this->document($host,$path,$resolvedPath);
        $xp = new \DOMXPath($doc);
        $root = null; $selector = '';
        foreach (['//*[@id="exhibit-blocks"]','//*[contains(concat(" ",normalize-space(@class)," ")," exhibit-blocks ")]','//*[@id="exhibit-page"]','//*[@id="exhibit"]','//*[@id="content"]','//main'] as $query) {
            $root = $xp->query($query)->item(0);
            if ($root) { $selector=$query; break; }
        }
        if (!$root) throw new \RuntimeException('No recognizable content container found; inspect source HTML.');
        $title = trim($xp->query('//h1')->item(0)?->textContent ?? $doc->title ?? '');
        $blocks = $xp->query('.//*[contains(concat(" ",normalize-space(@class)," ")," exhibit-block ")]',$root);
        $result = ['title'=>$title,'url'=>$source.$path,'resolved_url'=>$source.$resolvedPath,'selector'=>$selector,'blocks'=>[],'embeds'=>[],'standalone_embeds'=>[],'truncated'=>count($blocks)>50];
        $nodes = $blocks->length ? iterator_to_array($blocks) : [$root];
        foreach (array_slice($nodes,0,50) as $node) {
            $b=['layout'=>$node->getAttribute('class'),'html'=>'','text'=>'','images'=>[],'links'=>[],'items'=>[],'attachments'=>[],'settings'=>[],'embeds'=>[]];
            $b['truncated']=strlen($doc->saveHTML($node))>100000;
            $b['html']=substr($doc->saveHTML($node),0,100000);
            $b['text']=trim($node->textContent);
            foreach ($xp->query('.//iframe',$node) as $iframe) {
                $embed=self::describeEmbed($iframe);
                $b['embeds'][]=$embed;
            }
            foreach ($xp->query('.//*[contains(concat(" ",normalize-space(@class)," ")," exhibit-items ") or contains(concat(" ",normalize-space(@class)," ")," gallery ")]',$node) as $layout) {
                $b['settings'][]=$layout->getAttribute('class');
            }
            foreach ($xp->query('.//a[@href][.//img]',$node) as $anchor) {
                $id=$this->itemId($anchor->getAttribute('href'),$host);
                $container=$anchor->parentNode;
                $caption=$xp->query('.//*[contains(concat(" ",normalize-space(@class)," ")," exhibit-item-caption ")]',$container);
                $images=$xp->query('.//img',$anchor);
                foreach ($images as $img) {
                    $b['attachments'][]=['id'=>$id,'caption'=>$caption->length===0 ? '' : ($caption->length===1 && $images->length===1 && $xp->query('.//a[.//img]',$container)->length===1 ? trim($caption->item(0)->textContent) : null),'alt'=>$img->hasAttribute('alt')?$img->getAttribute('alt'):null,'class'=>$img->getAttribute('class'),'path'=>parse_url($img->getAttribute('src'),PHP_URL_PATH) ?: ''];
                }
            }
            foreach ($xp->query('.//img',$node) as $img) {
                $b['images'][]=['src'=>$img->getAttribute('src'),'alt'=>$img->getAttribute('alt'),'hasAlt'=>$img->hasAttribute('alt')];
            }
            foreach ($xp->query('.//a[@href]',$node) as $a) {
                $href=$a->getAttribute('href');
                $b['links'][]=['href'=>$href,'label'=>trim($a->textContent)];
                if ($id=$this->itemId($href,$host)) $b['items'][$id]=[];
            }
            foreach ($b['items'] as $id=>&$matches) {
                try { $matches=$this->db->fetchAllAssociative('SELECT DISTINCT r.item_id FROM omekaimport_record r INNER JOIN item i ON i.id = r.item_id WHERE r.endpoint IN (?, ?) AND r.remote_type = ? AND r.remote_id = ?',[$source.'/api',$source.'/api/','item',$id]); }
                catch (\Throwable $e) { $matches=null; }
            }
            unset($matches);
            $result['blocks'][]=$b;
        }
        foreach ($xp->query('.//iframe',$root) as $iframe) {
            $embed=self::describeEmbed($iframe);
            $result['embeds'][]=$embed;
            if ($blocks->length) {
                $insideBlock=false;
                for ($ancestor=$iframe->parentNode; $ancestor instanceof \DOMElement && $ancestor!==$root; $ancestor=$ancestor->parentNode) {
                    if (preg_match('~(?:^|\s)exhibit-block(?:\s|$)~',$ancestor->getAttribute('class'))) { $insideBlock=true; break; }
                }
                if (!$insideBlock) $result['standalone_embeds'][]=$embed;
            }
        }
        return $result;
    }
    public static function validateEmbedUrl($url)
    {
        $result=['supported'=>false,'valid'=>false,'provider'=>'Unsupported external embed','reason'=>'Provider is not approved.','url'=>null];
        if (!is_string($url) || $url==='' || strlen($url)>4096 || preg_match('~[\x00-\x20\x7f\\\\]~',$url) || preg_match('~%(?![0-9a-fA-F]{2})~',$url)) {
            $result['reason']='Embed URL is malformed or unsafe.';
            return $result;
        }
        $parts=parse_url($url);
        if ($parts===false || strtolower($parts['scheme']??'')!=='https' || isset($parts['user']) || isset($parts['pass']) || isset($parts['port']) || isset($parts['fragment'])) {
            $result['reason']='Only credential-free HTTPS embed URLs without ports or fragments are accepted.';
            return $result;
        }
        $provider=self::embedProviderRegistry()[strtolower($parts['host']??'')]??null;
        if (!$provider) return $result;
        $result['provider']=$provider['name'];
        $result['reason']=$provider['name'].' URL does not use the approved embed path or configuration.';
        if (($parts['path']??'')!==$provider['path']) {
            $result['reason']=$provider['name'].' URL does not use the approved embed path.';
            return $result;
        }
        $allowed=array_fill_keys(array_keys($provider['parameters']),true);
        $values=[];
        foreach (explode('&',$parts['query']??'') as $pair) {
            if ($pair==='' || !str_contains($pair,'=')) return $result;
            [$key,$value]=explode('=',$pair,2);
            $key=rawurldecode($key); $value=rawurldecode(str_replace('+','%20',$value));
            if (preg_match('~(?:^|_)(?:signature|sig|token|key|auth|access_token|expires|credential|policy)(?:$|_)|^x-amz-~i',$key)) {
                $result['reason']='Temporary signing credentials are not accepted.';
                return $result;
            }
            if (!isset($allowed[$key]) || array_key_exists($key,$values) || preg_match('~[\x00-\x20\x7f]~',$value)) {
                $result['reason']='An unapproved or duplicate configuration parameter was found.';
                return $result;
            }
            $values[$key]=$value;
        }
        foreach ($provider['required'] as $required) if (!isset($values[$required])) return $result;
        foreach ($values as $key=>$value) {
            $valid=match ($provider['parameters'][$key]) {
                'timeline_source'=>self::validTimelineSource($value),
                'token'=>preg_match('~^[A-Za-z0-9_-]{1,64}$~D',$value)===1,
                'language'=>preg_match('~^[A-Za-z]{2,3}(?:-[A-Za-z]{2,4})?$~D',$value)===1,
                'zoom'=>ctype_digit($value) && (int)$value>=1 && (int)$value<=10,
                'height'=>ctype_digit($value) && (int)$value>=100 && (int)$value<=1200,
                default=>false,
            };
            if (!$valid) return $result;
        }
        $result['supported']=true;
        $result['valid']=true;
        $result['reason']='Validated TimelineJS configuration; migration will use an accessible link fallback.';
        $result['url']=$url;
        return $result;
    }
    private static function validTimelineSource($source)
    {
        if (preg_match('~^[A-Za-z0-9_-]{10,200}$~D',$source)) return true;
        if (strlen($source)>2048 || preg_match('~[\x00-\x20\x7f\\\\]~',$source) || preg_match('~%(?![0-9a-fA-F]{2})~',$source)) return false;
        $parts=parse_url($source);
        if ($parts===false || strtolower($parts['scheme']??'')!=='https' || strtolower($parts['host']??'')!=='docs.google.com'
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port']) || isset($parts['fragment'])
            || !preg_match('~^/spreadsheets/d/[A-Za-z0-9_-]{10,200}/(?:pubhtml|edit)?$~D',$parts['path']??'')) return false;
        $allowed=['gid'=> '~^[0-9]{1,12}$~D','single'=>'~^true$~D','output'=>'~^html$~D','usp'=>'~^sharing$~D'];
        $seen=[];
        if (($parts['query']??'')!=='') {
            foreach (explode('&',$parts['query']) as $pair) {
                if ($pair==='' || !str_contains($pair,'=')) return false;
                [$key,$value]=explode('=',$pair,2);
                if (!isset($allowed[$key]) || isset($seen[$key]) || !preg_match($allowed[$key],$value)) return false;
                $seen[$key]=true;
            }
        }
        return true;
    }
    private static function embedProviderRegistry()
    {
        return [
            'cdn.knightlab.com'=>[
                'name'=>'Knight Lab TimelineJS',
                'path'=>'/libs/timeline3/latest/embed/index.html',
                'required'=>['source'],
                'parameters'=>[
                    'source'=>'timeline_source',
                    'font'=>'token',
                    'lang'=>'language',
                    'initial_zoom'=>'zoom',
                    'height'=>'height',
                ],
            ],
        ];
    }
    private static function describeEmbed(\DOMElement $iframe)
    {
        $result=self::validateEmbedUrl($iframe->getAttribute('src'));
        $title=trim(preg_replace('~[\x00-\x1f\x7f]+~',' ',strip_tags($iframe->getAttribute('title'))));
        $result['title']=$title!==''?substr($title,0,160):($result['provider']==='Knight Lab TimelineJS'?'TimelineJS interactive timeline':'External interactive content');
        return $result;
    }
    private function iframeFallback(\DOMElement $iframe)
    {
        $embed=self::describeEmbed($iframe);
        $doc=$iframe->ownerDocument;
        $paragraph=$doc->createElement('p');
        if ($embed['valid']) {
            $link=$doc->createElement('a');
            $link->setAttribute('href',$embed['url']);
            $link->appendChild($doc->createTextNode('Open '.$embed['title']));
            $paragraph->appendChild($doc->createTextNode($embed['provider'].' interactive content is not embedded in this Omeka S page. '));
            $paragraph->appendChild($link);
        } else {
            $paragraph->appendChild($doc->createTextNode('External embedded content was not imported: '.$embed['reason'].' Review the original page before importing.'));
        }
        return $paragraph;
    }
    private function validExhibit($path)
    {
        if (!preg_match('~^/exhibits/show/[A-Za-z0-9_%.-]+$~D',$path) || preg_match('~(?:^|/)(?:\.|\.\.)(?:/|$)~',$path)) throw new \RuntimeException('Select an exhibition root.');
        return $path;
    }
    private function validPage($path)
    {
        if (!preg_match('~^/exhibits/show/[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)+/?$~D',$path) || $this->itemId($path,'')) throw new \RuntimeException('Select an individual exhibition page.');
        return $path;
    }
    private function plan($preview)
    {
        $path = $this->validPage(parse_url($preview['url'],PHP_URL_PATH));
        if ($preview['truncated'] || $preview['selector'] !== '//*[@id="exhibit-blocks"]' || !$preview['title']) throw new \RuntimeException('Unsupported or incomplete content container.');
        $grid = ['grid_columns'=>'12','template_name'=>'','grid_column_gap'=>'10','grid_row_gap'=>'10'];
        $blocks=[$this->gridBlock(['o:layout'=>'pageTitle','o:data'=>[]],12)]; $warnings=[]; $substantiveContent=false;
        foreach ($preview['blocks'] as $b) {
            if ($b['truncated'] || !preg_match('~\b(layout-file-text|layout-gallery|layout-text)\b~',$b['layout'],$layout)) throw new \RuntimeException('Unsupported layout or truncated block.');
            if (count($b['images']) !== count($b['attachments']) || (!$b['attachments'] && $layout[1]!=='layout-text')) throw new \RuntimeException('Unresolved image attachment.');
            $attachments=[];
            foreach ($b['attachments'] as $a) {
                $matches=$b['items'][$a['id']] ?? [];
                if (count($matches)!==1) throw new \RuntimeException('Missing or ambiguous mapping for original item '.($a['id'] ?? 'unknown').'.');
                if ($a['caption']===null) throw new \RuntimeException('Ambiguous caption for original item '.$a['id'].'.');
                $item=$this->api->read('items',(int)$matches[0]['item_id'])->getContent();
                $media=$item->media();
                if (count($media)!==1) throw new \RuntimeException('Item '.$item->id().' does not have exactly one media file.');
                $attachments[]=['o:item'=>['o:id'=>$item->id()],'o:media'=>['o:id'=>$media[0]->id()],'o:caption'=>htmlspecialchars($a['caption'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')];
                if (!$a['alt']) $warnings[]='Review alt text for item '.$item->id().'.';
            }
            $mediaBlock=['o:layout'=>'media','o:data'=>['layout'=>'','media_display'=>$layout[1]==='layout-gallery'?'thumbnail':'','thumbnail_type'=>$layout[1]==='layout-gallery'?'square':'large','show_title_option'=>'no_title'],'o:attachment'=>$attachments];
            $doc=new \DOMDocument(); $doc->loadHTML('<?xml encoding="UTF-8">'.$b['html'],LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
            $xp=new \DOMXPath($doc);
            $relocatedFallbacks=[]; $validEmbed=false;
            foreach (iterator_to_array($xp->query('//iframe')) as $iframe) {
                $relocate=false;
                for ($ancestor=$iframe->parentNode; $ancestor instanceof \DOMElement; $ancestor=$ancestor->parentNode) {
                    if (preg_match('~(?:^|\s)(?:exhibit-items|gallery)(?:\s|$)~',$ancestor->getAttribute('class'))
                        || in_array(strtolower($ancestor->tagName),['nav','form','object','embed','script','style','svg'],true)) {
                        $relocate=true;
                        break;
                    }
                }
                if ($relocate) {
                    $validEmbed=$validEmbed || self::describeEmbed($iframe)['valid'];
                    $relocatedFallbacks[]=$this->iframeFallback($iframe);
                    $iframe->parentNode->replaceChild($doc->createComment('embed fallback relocated'),$iframe);
                }
            }
            foreach (iterator_to_array($xp->query('//*[contains(concat(" ",normalize-space(@class)," ")," exhibit-items ") or contains(concat(" ",normalize-space(@class)," ")," gallery ")]')) as $n) $n->parentNode->removeChild($n);
            $body=$doc->getElementsByTagName('body')->item(0);
            $sourceHtml='';
            foreach ($body->childNodes as $n) $sourceHtml.=$this->safeText($n);
            $sourceHasText=trim(strip_tags($sourceHtml))!=='';
            foreach (iterator_to_array($xp->query('//iframe')) as $iframe) {
                $embed=self::describeEmbed($iframe);
                $validEmbed=$validEmbed || $embed['valid'];
                $iframe->parentNode->replaceChild($this->iframeFallback($iframe),$iframe);
            }
            foreach ($relocatedFallbacks as $fallback) $body->appendChild($fallback);
            $html='';
            // Rebuild only safe text formatting; no remote attributes or executable HTML.
            foreach ($body->childNodes as $n) $html.=$this->safeText($n);
            $hasText=trim(strip_tags($html))!=='';
            $substantiveContent=$substantiveContent || $sourceHasText || (bool)$attachments || $validEmbed;
            $textBlock=['o:layout'=>'html','o:data'=>['html'=>$html]];
            $settings=implode(' ',$b['settings']);
            if ($layout[1]==='layout-file-text' && $hasText && preg_match('~(?:^|\s)(left|right)(?:\s|$)~',$settings,$side)) {
                $pair=$side[1]==='right' ? [$this->gridBlock($textBlock,7,'1'),$this->gridBlock($mediaBlock,5)] : [$this->gridBlock($mediaBlock,5,'1'),$this->gridBlock($textBlock,7)];
                array_push($blocks,...$pair);
            } elseif ($layout[1]==='layout-gallery') {
                // Keep each source gallery on its own full-width grid row.
                $mediaBlock['o:data']['layout']='horizontal';
                if (count($attachments)===1) {
                    $mediaBlock['o:data']['layout']='';
                    $blocks[]=$this->gridBlock($mediaBlock,3,'1');
                } else $blocks[]=$this->gridBlock($mediaBlock,12,'1');
                if ($hasText) $blocks[]=$this->gridBlock($textBlock,12,'1');
            } else {
                if ($attachments) $blocks[]=$this->gridBlock($mediaBlock,12,'1');
                if ($hasText) $blocks[]=$this->gridBlock($textBlock,12,'1');
            }
        }
        foreach ($preview['standalone_embeds']??[] as $embed) {
            $fallback='<p>'.htmlspecialchars($embed['provider'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').' interactive content was not part of a recognized source block. ';
            if ($embed['valid']) {
                $fallback.='<a href="'.htmlspecialchars($embed['url'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'">'.htmlspecialchars('Open '.$embed['title'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</a>';
                $substantiveContent=true;
            } else {
                $fallback.='Unsupported embedded content was not imported; review the original page.';
            }
            $blocks[]=$this->gridBlock(['o:layout'=>'html','o:data'=>['html'=>$fallback.'</p>']],12,'1');
            $warnings[]=$embed['valid']?'External TimelineJS content is represented by a reviewed, accessible link; native iframe rendering is not supported by this importer.':'Unsupported external embed detected; its interactive content was not imported.';
        }
        if (!$substantiveContent) throw new \RuntimeException('No importable substantive content remains; unsupported or empty source content cannot create a title-only page.');
        foreach ($preview['embeds']??[] as $embed) {
            if ($embed['valid']) $warnings[]='External TimelineJS content is represented by a reviewed, accessible link; native iframe rendering is not supported by this importer.';
            else $warnings[]='Unsupported external embed detected; its interactive content was not imported.';
        }
        $requiresEmbedReview=!empty($preview['embeds']);
        if ($requiresEmbedReview) $warnings[]='Administrator review and explicit approval are required before creating a page containing external embed fallbacks.';
        $slug='eei-'.strtolower(preg_replace('~[^a-zA-Z0-9-]+~','-',basename(rtrim($path,'/'))));
        $slug=substr($slug,0,100);
        return ['blocks'=>$blocks,'layout_data'=>$grid,'slug'=>$slug,'warnings'=>array_values(array_unique($warnings)),'requires_embed_review'=>$requiresEmbedReview,'fingerprint'=>hash('sha256',json_encode([$preview['url'],$preview['resolved_url'],$preview['title'],$grid,$blocks,$requiresEmbedReview],JSON_THROW_ON_ERROR))];
    }
    private function gridBlock(array $block, int $span, string $position='auto'): array
    {
        $block['o:layout_data']=['grid_column_position'=>$position,'grid_column_span'=>(string)$span];
        return $block;
    }
    private function safeText($n)
    {
        if ($n instanceof \DOMText) return htmlspecialchars($n->nodeValue,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        if (!$n instanceof \DOMElement) return '';
        $tag=strtolower($n->tagName);
        if (in_array($tag,['script','style','iframe','object','embed','img','svg','form','nav'],true)) return '';
        $inner=''; foreach ($n->childNodes as $child) $inner.=$this->safeText($child);
        if ($tag==='a') {
            $href=$n->getAttribute('href');
            if (preg_match('~^https?://~i',$href) && filter_var($href,FILTER_VALIDATE_URL)) return '<a href="'.htmlspecialchars($href,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'">'.$inner.'</a>';
            return $inner;
        }
        if ($tag==='br') return '<br>';
        return in_array($tag,['p','strong','b','em','i','u','ul','ol','li','blockquote','h2','h3','h4','h5','h6','sup','sub'],true)?'<'.$tag.'>'.$inner.'</'.$tag.'>':$inner;
    }
    private function itemId($href,$host)
    {
        $parts=parse_url($href);
        if ($parts===false || isset($parts['user']) || isset($parts['port'])) return null;
        if (isset($parts['host']) && (strtolower($parts['host'])!==$host || (isset($parts['scheme']) && strtolower($parts['scheme'])!=='https'))) return null;
        if (isset($parts['scheme']) && !isset($parts['host'])) return null;
        if (preg_match('~^/(?:items/show|exhibits/show/[^/]+/item)/([1-9][0-9]{0,9})/?$~D',$parts['path'] ?? '',$m)) return (int)$m[1];
        return null;
    }
    private function path($href,$host,$basePath='/exhibits/browse')
    {
        return self::normalizeExhibitPath($href,$host,$basePath);
    }
    public static function fetchSource($host,$path,$resolve=null,$request=null)
    {
        if (!preg_match('~^[a-z0-9][a-z0-9-]*\.omeka\.net$~D',$host)) throw new \RuntimeException('Invalid source hostname.');
        $initialPath=parse_url($path,PHP_URL_PATH);
        if (preg_match('~^/exhibits/show/([^/]+)(?:/|$)~D',(string)$initialPath,$m)) {
            $scope='/exhibits/show/'.$m[1];
        } elseif (preg_match('~^/exhibits(?:/browse)?/?$~D',(string)$initialPath)) {
            $scope=null;
        } else throw new \RuntimeException('Invalid source request path.');
        $current=self::redirectPath($host,$path,'/',$scope);
        $seen=[]; $hops=0;
        while (true) {
            if (isset($seen[$current])) throw new \RuntimeException('Redirect rejected: redirect loop detected.');
            $seen[$current]=true;
            $ip=$resolve ? $resolve($host) : gethostbyname($host);
            if (!self::publicAddress($ip)) throw new \RuntimeException('Source request rejected: hostname did not resolve to a public IPv4 address.');
            $response=$request ? $request($host,$current,$ip) : self::sourceRequest($host,$current,$ip);
            $status=$response['status'];
            if ($status===200) return ['body'=>$response['body'],'path'=>$current];
            if (!in_array($status,[301,302,303,307,308],true)) throw new \RuntimeException('Source request failed (HTTP '.$status.').');
            if ($hops>=5) throw new \RuntimeException('Redirect rejected: maximum of five hops exceeded.');
            if (!isset($response['location']) || !is_string($response['location']) || $response['location']==='') throw new \RuntimeException('Redirect rejected: missing or ambiguous Location header.');
            $current=self::redirectPath($host,$response['location'],$current,$scope);
            ++$hops;
        }
    }
    private static function publicAddress($ip)
    {
        if (!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4|FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE)) return false;
        $octets=array_values(unpack('C4',inet_pton($ip)));
        [$a,$b,$c]=$octets;
        return !($a===0 || $a===10 || $a===127 || $a>=224
            || ($a===100 && $b>=64 && $b<=127) || ($a===169 && $b===254)
            || ($a===172 && $b>=16 && $b<=31)
            || ($a===192 && (($b===0 && ($c===0 || $c===2)) || ($b===88 && $c===99) || $b===168))
            || ($a===198 && ($b===18 || $b===19 || ($b===51 && $c===100)))
            || ($a===203 && $b===0 && $c===113));
    }
    private static function redirectPath($host,$location,$base,$scope)
    {
        if (!is_string($location) || $location==='' || strlen($location)>4096 || preg_match('~[\x00-\x20\x7f\\\\]~',$location) || preg_match('~%(?![0-9a-fA-F]{2})~',$location)) throw new \RuntimeException('Redirect rejected: malformed destination URL.');
        $parts=parse_url($location);
        if ($parts===false || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) throw new \RuntimeException('Redirect rejected: malformed destination URL or credentials.');
        if (isset($parts['scheme']) && strtolower($parts['scheme'])!=='https') throw new \RuntimeException('Redirect rejected: only HTTPS is permitted.');
        if (isset($parts['host']) && strtolower($parts['host'])!==$host) throw new \RuntimeException('Redirect rejected: destination hostname differs from the source.');
        if (isset($parts['port']) && $parts['port']!==443) throw new \RuntimeException('Redirect rejected: destination port is not permitted.');
        if (isset($parts['scheme']) && !isset($parts['host'])) throw new \RuntimeException('Redirect rejected: malformed destination URL.');
        $path=$parts['path']??'';
        $baseParts=parse_url($base);
        if ($path==='') {
            $path=isset($parts['host']) ? '/' : ($baseParts['path']??'/');
        } elseif ($path[0]!=='/') {
            $basePath=$baseParts['path']??'/';
            $path=substr($basePath,0,strrpos($basePath,'/')+1).$path;
        }
        $trailing=substr($path,-1)==='/'; $segments=[];
        foreach (explode('/',$path) as $segment) {
            if ($segment==='' || $segment==='.') continue;
            if ($segment==='..') { array_pop($segments); continue; }
            $decoded=rawurldecode($segment);
            if (!preg_match('~^[A-Za-z0-9_.-]+$~D',$decoded) || $decoded==='.' || $decoded==='..') throw new \RuntimeException('Redirect rejected: malformed or unsafe destination path.');
            $segments[]=$segment;
        }
        $path='/'.implode('/',$segments).($trailing && $segments ? '/' : '');
        if ($scope===null) {
            if (!preg_match('~^/exhibits(?:/browse)?/?$~D',$path)) throw new \RuntimeException('Redirect rejected: destination is outside the exhibition directory.');
        } elseif ($path!==$scope && $path!==$scope.'/' && !str_starts_with($path,$scope.'/')) {
            throw new \RuntimeException('Redirect rejected: destination is outside the selected exhibition.');
        } elseif (isset($parts['query'])) {
            throw new \RuntimeException('Redirect rejected: exhibition destination must not have a query string.');
        } elseif (preg_match('~^'.preg_quote($scope,'~').'/item/[1-9][0-9]*/?$~D',$path)) {
            throw new \RuntimeException('Redirect rejected: item URLs are not exhibition pages.');
        }
        $query=$parts['query']??'';
        if ($query!=='' && !preg_match('~^page=[1-9][0-9]*$~D',$query)) throw new \RuntimeException('Redirect rejected: only directory pagination queries are permitted.');
        return $path.($query!==''?'?'.$query:'');
    }
    private static function sourceRequest($host,$path,$ip)
    {
        $ch=curl_init('https://'.$host.$path); $body=''; $location=null; $headerBytes=0; $headersTooLarge=false;
        curl_setopt_array($ch,[CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>15,CURLOPT_RESOLVE=>[$host.':443:'.$ip],CURLOPT_PROXY=>'',CURLOPT_USERAGENT=>'ExpressExhibitImporter/0.0.9.4',
            CURLOPT_HEADERFUNCTION=>function($ch,$header) use (&$location,&$headerBytes,&$headersTooLarge) {
                $headerBytes+=strlen($header);
                if ($headerBytes>65536) { $headersTooLarge=true; return 0; }
                if (preg_match('~^HTTP/\\S+\\s+\\d{3}~i',$header)) $location=null;
                elseif (stripos($header,'Location:')===0) $location=$location===null ? trim(substr($header,9)) : false;
                return strlen($header);
            },
            CURLOPT_WRITEFUNCTION=>function($ch,$chunk) use (&$body) { if(strlen($body)+strlen($chunk)>2000000) return 0; $body.=$chunk; return strlen($chunk); }]);
        $ok=curl_exec($ch); $status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE); $err=curl_error($ch); curl_close($ch);
        if (!$ok) throw new \RuntimeException('Source request failed (HTTP '.$status.'): '.($headersTooLarge?'response headers exceed size limit':$err));
        return ['status'=>$status,'body'=>$body,'location'=>$location];
    }
    protected function document($host,$path,&$resolvedPath=null)
    {
        $response=self::fetchSource($host,$path);
        $resolvedPath=$response['path'];
        $doc=new \DOMDocument(); $doc->loadHTML($response['body'],LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING); return $doc;
    }
}
