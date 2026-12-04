<?php

namespace App\Jobs;

use App\Services\AcompanhamentoCertificados as Monitor;

use App\Mail\EmailCertificado;
use App\Mail\EmailCertificadoSemAnexo;
use App\Models\Submissao\Evento;
use App\Models\Users\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use App\Jobs\Middleware\RitmoCertificados;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class EnviarCertificadoJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    public $acompanhamentoId = null;

    public $tries = 0;
    public $maxExceptions = 3;
    public $backoff = 60;
    public $timeout = 60;

    public $certificadoId;
    public $destinatarioId;
    public $evento_id;
    public $cargo;
    public $path;

    protected $semAnexo = false;
    protected $validacaoHash;

    /**
     * Create a new job instance.
     */
    public function __construct($destinatarioId, $cargo, $certificadoId, $evento_id, $path, $semAnexo = false, $validacaoHash = null, $acompanhamentoId = null)
    {
        $this->acompanhamentoId = $acompanhamentoId;
        $this->destinatarioId = $destinatarioId;
        $this->cargo = $cargo;
        $this->evento_id = $evento_id;
        $this->certificadoId = $certificadoId;
        $this->path = $path;
        $this->semAnexo = $semAnexo;
        $this->validacaoHash = $validacaoHash;

    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {



        $user = User::find($this->destinatarioId);
        $evento = Evento::find($this->evento_id);

        if (! $user) {
            Log::warning("EnviarCertificadoJob: user not found: {$this->destinatarioId}");
            $this->fail(new RuntimeException("Usuario nao encontrado: {$this->destinatarioId}"));
            return;
        }
        if (! $evento) {
            Log::warning("EnviarCertificadoJob: evento not found: {$this->evento_id}");
            $this->fail(new RuntimeException("Evento nao encontrado: {$this->evento_id}"));
            return;
        }

        if (is_null($user->email) || $user->email === '') {
            Log::warning("EnviarCertificadoJob: user sem e-mail: {$this->destinatarioId}");
            $this->fail(new RuntimeException("Usuario sem email: {$this->destinatarioId}"));
            return;
        }

        if ($this->semAnexo) {
            $link = route('certificado.view', urlencode($this->validacaoHash));
            Mail::to($user->email)->send(new EmailCertificadoSemAnexo($user, $this->cargo, $evento->nome, $link));
        } else {
            if (! Storage::disk('local')->exists($this->path)) {
                throw new RuntimeException('Arquivo do certificado não encontrado.');
            }
            $pdf = Storage::disk('local')->get($this->path);
            Mail::to($user->email)->send(new EmailCertificado($user, $this->cargo, $evento->nome, $pdf));
        }
    }

    public function middleware(): array
    {
        return [new RitmoCertificados, new \App\Jobs\Middleware\AcompanharEnvioCertificado];
    }
    public function failed(Throwable $exception)
    {
        Monitor::falha($this->acompanhamentoId, 'envio');
        Log::error("EnviarCertificadoJob failed user={$this->destinatarioId}: {$exception->getMessage()}");
    }

    public function uniqueId(): string
    {
        return ($this->acompanhamentoId ? "monitor-{$this->acompanhamentoId}-" : '')."certificado-{$this->certificadoId}-destinatario-{$this->destinatarioId}";
    }

}
