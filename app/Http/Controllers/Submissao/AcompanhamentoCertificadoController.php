<?php

namespace App\Http\Controllers\Submissao;

use App\Http\Controllers\Controller;
use App\Models\Submissao\Certificado;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AcompanhamentoCertificadoController extends Controller
{
    public function __invoke(Request $request, Certificado $certificado)
    {
        $evento = $certificado->evento;
        $this->authorize('isCoordenadorOrCoordenadorDaComissaoOrganizadora', $evento);
        $request->validate(['lote' => 'nullable|uuid', 'busca' => 'nullable|string|max:255',
            'estado' => 'nullable|in:pendente,enviado,falhou']);
        $base = DB::table('certificado_processamentos')->where('certificado_id', $certificado->id);
        $lotes = (clone $base)->select('lote')->selectRaw('MIN(created_at) as data')->groupBy('lote')->orderByDesc('data')->get();
        if ($request->filled('lote')) $base->where('lote', $request->lote);
        $resumo = (clone $base)->selectRaw("COUNT(*) as total,
            SUM(CASE WHEN geracao = 'gerado' THEN 1 ELSE 0 END) as gerados,
            SUM(CASE WHEN envio = 'enviado' THEN 1 ELSE 0 END) as enviados,
            SUM(CASE WHEN geracao = 'falhou' OR envio = 'falhou' THEN 1 ELSE 0 END) as falhas")->first();
        $pendentes = $resumo->total - $resumo->enviados - $resumo->falhas;
        if ($request->filled('busca')) {
            $busca = '%'.mb_strtolower($request->busca).'%';
            $base->where(fn ($q) => $q->whereRaw('LOWER(nome) LIKE ?', [$busca])->orWhereRaw('LOWER(email) LIKE ?', [$busca]));
        }
        if ($request->estado === 'enviado') $base->where('envio', 'enviado');
        if ($request->estado === 'falhou') $base->where(fn ($q) => $q->where('geracao', 'falhou')->orWhere('envio', 'falhou'));
        if ($request->estado === 'pendente') $base->where('geracao', '!=', 'falhou')->whereNotIn('envio', ['enviado', 'falhou']);
        $registros = $base->orderByDesc('id')->paginate(25)->withQueryString();
        return view('coordenador.certificado.acompanhamento', compact('evento', 'certificado', 'lotes', 'resumo', 'pendentes', 'registros'));
    }
}
