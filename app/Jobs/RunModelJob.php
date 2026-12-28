<?php

namespace App\Jobs;

use App\Models\ModelRun;
use App\Services\Model\ModelRunner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RunModelJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 600;

    public function __construct(public ModelRun $run)
    {
    }

    public function handle(ModelRunner $runner): void
    {
        $runner->run($this->run->scenario, $this->run->user_id, $this->run);
    }
}
