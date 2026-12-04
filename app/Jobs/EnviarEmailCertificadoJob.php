<?php

namespace App\Jobs;

use App\Services\AcompanhamentoCertificados as Monitor;

use App\Jobs\Middleware\RitmoCertificados;
use App\Mail\EmailCertificado;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;

class EnviarEmailCertificadoJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $acompanhamentoId = null;

    public $tries = 0;
    public $maxExceptions = 3;
    public $timeout = 60;
    public $backoff = 60;
    public $conteudoPdf;

    public function __construct(public string $email, public $mensagem, $acompanhamentoId = null)
    {
        $this->acompanhamentoId = $acompanhamentoId;
        if ($mensagem instanceof EmailCertificado) {
            $pdf = $mensagem->pdf;
            // Evita serializar o DomPDF e bytes binários no payload JSON da fila.
            $this->conteudoPdf = base64_encode(is_string($pdf) ? $pdf : $pdf->output());
            $mensagem->pdf = null;
        }
    }

    public function failed(\Throwable $exception): void
    {
        Monitor::falha($this->acompanhamentoId, 'envio');
    }

    public function middleware(): array
    {
        return [new RitmoCertificados, new \App\Jobs\Middleware\AcompanharEnvioCertificado];
    }

    public function handle(): void
    {
        if ($this->conteudoPdf !== null) {
            $this->mensagem->pdf = base64_decode($this->conteudoPdf);
        }
        Mail::to($this->email)->send($this->mensagem);
    }
}
