<?php

namespace App\Jobs;

use App\Mail\EmailCertificado;
use App\Mail\EmailCertificadoSemAnexo;
use App\Models\Submissao\Atividade;
use App\Models\Submissao\Certificado;
use App\Services\AcompanhamentoCertificados as Monitor;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Throwable;

class GerarCertificadoAtividadeJob implements ShouldQueue
{
    use Dispatchable, Queueable;

    public $tries = 3;
    public $backoff = 60;
    public $timeout = 60;

    public function __construct(
        public int $certificadoId,
        public int $eventoId,
        public int $destinatarioId,
        public int $atividadeId,
        public bool $semAnexo,
        public int $acompanhamentoId,
    ) {}

    public function handle(Dispatcher $fila): void
    {
        $registro = DB::table('certificado_processamentos')->where('id', $this->acompanhamentoId);
        if (! (clone $registro)->where('geracao', '!=', 'gerado')->update([
            'geracao' => 'gerando', 'erro' => null, 'updated_at' => now(),
        ])) {
            return;
        }
        $certificado = Certificado::where('evento_id', $this->eventoId)->findOrFail($this->certificadoId);
        $evento = $certificado->evento;
        $atividade = Atividade::where('eventoId', $this->eventoId)->findOrFail($this->atividadeId);
        $user = $atividade->users()->whereKey($this->destinatarioId)->firstOrFail();
        if (empty($user->email)) {
            throw new \RuntimeException('Destinatário sem e-mail.');
        }

        $validacao = Hash::make(bin2hex(random_bytes(24)));
        $link = route('certificado.view', ['hash' => urlencode($validacao)], true);
        $cargo = "inscrito na atividade {$atividade->titulo}";
        if ($this->semAnexo) {
            $mensagem = new EmailCertificadoSemAnexo($user, $cargo, $evento->nome, $link);
        } else {
            $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', [
                'texto' => $certificado->texto, 'validacao' => $validacao,
                'qrcode' => base64_encode(QrCode::color(106, 63, 89)->backgroundColor(255, 245, 227, 0)->generate($link)),
                'certificado' => $certificado, 'user' => $user, 'atividade' => $atividade,
                'cargo' => $cargo, 'evento' => $evento,
                'dataHoje' => $certificado->data->isoFormat('LL'), 'now' => now()->isoFormat('LL'),
            ])->setPaper('a4', 'landscape');
            $mensagem = new EmailCertificado($user, $cargo, $evento->nome, $pdf->output());
        }

        $envio = new EnviarEmailCertificadoJob($user->email, $mensagem, $this->acompanhamentoId);
        DB::transaction(function () use ($registro, $certificado, $user, $validacao, $fila, $envio) {
            if ($registro->lockForUpdate()->value('geracao') === 'gerado') {
                return;
            }
            $certificado->usuarios()->attach($user->id, [
                'validacao' => $validacao, 'atividade_id' => $this->atividadeId,
            ]);
            Monitor::atualizar($this->acompanhamentoId, ['geracao' => 'gerado', 'gerado_em' => now()]);
            $fila->dispatch($envio);
        });
    }

    public function failed(Throwable $exception): void
    {
        Monitor::falha($this->acompanhamentoId, 'geracao');
    }
}
