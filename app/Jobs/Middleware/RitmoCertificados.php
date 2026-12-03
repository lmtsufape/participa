<?php

namespace App\Jobs\Middleware;

use Illuminate\Support\Facades\Cache;

class RitmoCertificados
{
    public function handle($job, $next): void
    {
        $lock = Cache::lock('certificados:envio:lock', 75);
        if (! $lock->get()) {
            $job->release(5);
            return;
        }

        try {
            $agora = now()->timestamp;
            $estado = Cache::get('certificados:envio:ritmo', ['proximo' => 0, 'quantidade' => 0]);
            if ($estado['proximo'] > $agora) {
                $job->release($estado['proximo'] - $agora);
                return;
            }

            // Conta também tentativas com falha: o SMTP pode já ter recebido a mensagem.
            $quantidade = ($estado['quantidade'] % 10) + 1;
            Cache::put('certificados:envio:ritmo', [
                'proximo' => $agora + ($quantidade === 10 ? 15 : 5),
                'quantidade' => $quantidade,
            ], now()->addDay());

            $next($job);
        } finally {
            $lock->release();
        }
    }
}
