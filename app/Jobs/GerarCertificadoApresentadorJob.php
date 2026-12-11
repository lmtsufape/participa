<?php

namespace App\Jobs;

use App\Mail\EmailCertificado;
use App\Mail\EmailCertificadoSemAnexo;
use App\Models\Submissao\Certificado;
use App\Models\Submissao\Evento;
use App\Models\Submissao\Trabalho;
use App\Models\Users\User;
use App\Services\AcompanhamentoCertificados as Monitor;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Throwable;

class GerarCertificadoApresentadorJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;
    public $backoff = 60;
    public $timeout = 60;

    public function __construct(
        public int $certificadoId,
        public int $eventoId,
        public int $destinatarioId,
        public int $trabalhoId,
        public bool $semAnexo,
        public string $validacao,
        public int $acompanhamentoId,
    ) {}

    public function handle(): void
    {
        Monitor::atualizar($this->acompanhamentoId, ['geracao' => 'gerando', 'erro' => null]);
        $certificado = Certificado::where('evento_id', $this->eventoId)->findOrFail($this->certificadoId);
        $evento = Evento::findOrFail($this->eventoId);
        $user = User::findOrFail($this->destinatarioId);
        $trabalho = Trabalho::where('eventoId', $this->eventoId)->findOrFail($this->trabalhoId);
        if (empty($user->email)) throw new \RuntimeException('Destinatário sem e-mail.');

        $validacao = $this->validacao;
        $coautores = $trabalho->coautors()->with('user')->get()->pluck('user.name')->join(', ', ' e ');
        $texto = preg_replace('/%MSG_COAUTORES=(.*?)%/', $coautores !== '' ? '$1' : '', $certificado->texto);
        if ($this->semAnexo) {
            $mensagem = new EmailCertificadoSemAnexo($user, 'apresentador de trabalho', $evento->nome,
                route('certificado.view', urlencode($validacao)));
        } else {
            $qrcode = base64_encode(QrCode::color(106, 63, 89)->backgroundColor(255, 245, 227, 0)
                ->generate(route('certificado.view', ['hash' => urlencode($validacao)], true)));
            $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', [
                'texto' => $texto, 'qrcode' => $qrcode, 'validacao' => $validacao,
                'certificado' => $certificado, 'user' => $user, 'trabalho' => $trabalho,
                'coautores' => $coautores, 'cargo' => 'Apresentador', 'evento' => $evento,
                'dataHoje' => $certificado->data->isoFormat('LL'), 'now' => now()->isoFormat('LL'),
            ])->setPaper('a4', 'landscape');
            // Apenas memória e payload temporário da fila; não cria arquivo no Storage.
            $mensagem = new EmailCertificado($user, 'apresentador de trabalho', $evento->nome, $pdf->output());
        }

        $envio = new EnviarEmailCertificadoJob($user->email, $mensagem, $this->acompanhamentoId);
        // O código permanece estável nas tentativas, evitando duplicar o registro de emissão.
        if (! DB::table('certificado_user')->where('certificado_id', $certificado->id)
            ->where('validacao', $validacao)->exists()) {
            $certificado->usuarios()->attach($user->id, ['validacao' => $validacao, 'trabalho_id' => $trabalho->id]);
        }
        Monitor::atualizar($this->acompanhamentoId, ['geracao' => 'gerado', 'gerado_em' => now()]);
        app(\Illuminate\Contracts\Bus\Dispatcher::class)->dispatch($envio);
    }

    public function failed(Throwable $exception): void
    {
        Monitor::falha($this->acompanhamentoId, 'geracao');
    }
}
