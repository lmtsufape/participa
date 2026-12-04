<?php

namespace App\Jobs\Middleware;

use App\Services\AcompanhamentoCertificados as Monitor;
use Illuminate\Support\Facades\DB;

class AcompanharEnvioCertificado
{
    public function handle($job, $next): void
    {
        $id = $job->acompanhamentoId ?? null;
        if ($id) {
            Monitor::atualizar($id, ['envio' => 'enviando', 'tentativas' => DB::raw('tentativas + 1'), 'erro' => null]);
        }
        try {
            $next($job);
            if (! $job->job?->hasFailed()) Monitor::enviado($id);
        } catch (\Throwable $e) {
            Monitor::atualizar($id, ['envio' => 'aguardando', 'erro' => 'Tentativa sem sucesso; aguardando nova tentativa.']);
            throw $e;
        }
    }
}
