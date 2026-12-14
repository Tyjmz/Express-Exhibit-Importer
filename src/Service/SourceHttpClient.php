<?php
namespace ExpressExhibitImporter\Service;

class SourceHttpClient
{
    // The caller must validate the host, path and public IP before each request.
    public function request($host,$path,$ip,?OperationBudget $budget=null)
    {
        $ch=curl_init('https://'.$host.$path); $body=''; $location=null; $retryAfter=null; $responseStatus=0; $headerBytes=0; $headersTooLarge=false;
        $timeoutMs=$budget===null ? null : max(1,$budget->remainingMilliseconds());
        $timeouts=$budget===null ? [CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>15]
            : [CURLOPT_CONNECTTIMEOUT_MS=>min(8000,$timeoutMs),CURLOPT_TIMEOUT_MS=>min(15000,$timeoutMs)];
        curl_setopt_array($ch,$timeouts+[CURLOPT_FOLLOWLOCATION=>false,CURLOPT_RESOLVE=>[$host.':443:'.$ip],CURLOPT_PROXY=>'',CURLOPT_USERAGENT=>'ExpressExhibitImporter/0.0.9.6',
            CURLOPT_HEADERFUNCTION=>function($ch,$header) use (&$location,&$retryAfter,&$responseStatus,&$headerBytes,&$headersTooLarge) {
                $headerBytes+=strlen($header);
                if ($headerBytes>65536) { $headersTooLarge=true; return 0; }
                if (preg_match('~^HTTP/\\S+\\s+(\\d{3})~i',$header,$match)) { $location=null; $retryAfter=null; $responseStatus=(int)$match[1]; }
                elseif (stripos($header,'Location:')===0) $location=$location===null ? trim(substr($header,9)) : false;
                elseif (stripos($header,'Retry-After:')===0) $retryAfter=$retryAfter===null ? trim(substr($header,12)) : false;
                return strlen($header);
            },
            CURLOPT_WRITEFUNCTION=>function($ch,$chunk) use (&$body,&$responseStatus) { if ($responseStatus===429 || strlen($body)+strlen($chunk)>2000000) return 0; $body.=$chunk; return strlen($chunk); }]);
        $ok=curl_exec($ch); $status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE); $err=curl_error($ch); curl_close($ch);
        if ($status===429 && !$ok) return ['status'=>$status,'body'=>'','location'=>null,'retry_after'=>$headersTooLarge ? null : $retryAfter];
        if (!$ok) throw new \RuntimeException('Source request failed (HTTP '.$status.'): '.($headersTooLarge?'response headers exceed size limit':$err));
        return ['status'=>$status,'body'=>$body,'location'=>$location,'retry_after'=>$retryAfter];
    }
}
