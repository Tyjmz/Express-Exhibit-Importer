<?php
namespace ExpressExhibitImporter\Service;

class OperationBudgetException extends \RuntimeException {}

class OperationBudget
{
    private $started;
    private $seconds;
    private $requestLimit;
    private $requests=0;
    private $initialMemory;
    private $memoryReserve;
    private $memoryGrowthLimit;
    private $memoryLimit;

    public function __construct($seconds=25,$requestLimit=80,$memoryReserve=16777216,$memoryGrowthLimit=33554432)
    {
        $this->started=hrtime(true);
        $executionLimit=(int)ini_get('max_execution_time');
        $this->seconds=$executionLimit>0 ? min($seconds,max(1,$executionLimit-3)) : $seconds;
        $this->requestLimit=$requestLimit;
        $this->initialMemory=memory_get_usage(true);
        $this->memoryReserve=$memoryReserve;
        $this->memoryGrowthLimit=$memoryGrowthLimit;
        $limit=trim((string)ini_get('memory_limit'));
        if (preg_match('/^(\d+)\s*([KMG]?)$/iD',$limit,$m)) {
            $factor=[''=>1,'K'=>1024,'M'=>1048576,'G'=>1073741824][strtoupper($m[2])];
            $this->memoryLimit=(float)$m[1]*$factor;
        } else {
            $this->memoryLimit=null;
        }
    }

    public function check()
    {
        if ($this->remainingMilliseconds()<=0) throw new OperationBudgetException('Operation time budget exhausted.');
        $this->checkMemory(0);
    }

    public function checkAdditionalMemory($bytes)
    {
        $this->check();
        $this->checkMemory($bytes);
    }

    private function checkMemory($additional)
    {
        $memory=memory_get_usage(true);
        if ($memory-$this->initialMemory+$additional>=$this->memoryGrowthLimit
            || ($this->memoryLimit!==null && $memory+$additional+$this->memoryReserve>=$this->memoryLimit)) {
            throw new OperationBudgetException('Operation memory budget or reserved headroom exhausted.');
        }
    }

    public function beforeRequest()
    {
        $this->check();
        if ($this->requests >= $this->requestLimit) throw new OperationBudgetException('Operation source request limit exhausted.');
        ++$this->requests;
    }

    public function remainingMilliseconds()
    {
        return (int)max(0,floor($this->seconds*1000-(hrtime(true)-$this->started)/1000000));
    }

    public function requests() { return $this->requests; }
}
