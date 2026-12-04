<?php

namespace App\Services;

use App\Models\Submissao\Palestrante;
use App\Models\Users\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AcompanhamentoCertificados
{
    public static function iniciar($certificadoId, array $ids, bool $palestrantes = false): array
    {
        $lote = (string) Str::uuid();
        $pessoas = ($palestrantes ? Palestrante::query() : User::query())->whereIn('id', $ids)->get()->keyBy('id');
        return DB::transaction(function () use ($ids, $pessoas, $lote, $certificadoId) {
            $registros = [];
            foreach ($ids as $i => $id) {
                $pessoa = $pessoas->get($id);
                $registros[$i] = DB::table('certificado_processamentos')->insertGetId([
                    'certificado_id' => $certificadoId, 'lote' => $lote, 'destinatario_id' => $id,
                    'nome' => $pessoa?->name ?? $pessoa?->nome, 'email' => $pessoa?->email,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            return $registros;
        });
    }

    public static function atualizar($id, array $dados): void
    {
        if ($id) DB::table('certificado_processamentos')->where('id', $id)->update($dados + ['updated_at' => now()]);
    }

    public static function falha($id, string $etapa): void
    {
        self::atualizar($id, [$etapa => 'falhou', 'erro' => $etapa === 'geracao'
            ? 'Não foi possível preparar ou agendar o certificado. Consulte o log do servidor.'
            : 'O envio falhou após as tentativas disponíveis. Verifique o endereço e o serviço de e-mail.']);
    }

    // Nunca repetir um e-mail já aceito por falha ao gravar o acompanhamento.
    public static function enviado($id): void
    {
        try {
            self::atualizar($id, ['envio' => 'enviado', 'enviado_em' => now(), 'erro' => null]);
        } catch (\Throwable $e) {
            Log::error('E-mail aceito, mas acompanhamento não foi atualizado.', ['processamento_id' => $id]);
        }
    }
}
