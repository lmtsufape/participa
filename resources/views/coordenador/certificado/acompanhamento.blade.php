@extends('coordenador.detalhesEvento')
@section('menu')
<div class="container py-4">
    <h1>Geração e envio de certificados</h1>
    <h4 style="color: #3d93a9">{{ $certificado->nome }}</h4>
    <div class="d-flex flex-wrap gap-2 mb-4">
        <a class="btn btn-outline-primary" href="{{ route('coord.listarCertificados', ['eventoId' => $evento->id]) }}">Voltar aos modelos</a>
        <a class="btn btn-outline-primary" href="{{ route('coord.listarEmissoes', $certificado) }}">Listar certificados emitidos</a>
        <a class="btn btn-primary" href="{{ request()->fullUrl() }}">Atualizar acompanhamento</a>
    </div>
    <p class="text-muted">Acompanhamento das novas solicitações. Emissões anteriores continuam na lista de emitidos, sem histórico de envio.</p>
    <div class="row mb-3">
        @foreach (['Solicitados' => $resumo->total, 'Preparados (PDF ou link)' => $resumo->gerados, 'E-mails enviados' => $resumo->enviados, 'Pendentes' => $pendentes, 'Com falha' => $resumo->falhas] as $titulo => $valor)
        <div class="col mb-2"><div class="card h-100" style="border-top: 3px solid #3d93a9"><div class="card-body"><div>{{ $titulo }}</div><strong class="fs-3">{{ $valor ?: 0 }}</strong></div></div></div>
        @endforeach
    </div>
    <form method="GET" class="card card-body mb-3" id="filtros-acompanhamento">
        <div class="row g-3">
            <div class="col-md-5"><label for="lote">Solicitação / lote</label><select class="form-select" name="lote" id="lote"><option value="">Todos os lotes</option>
                @foreach ($lotes as $lote)<option value="{{ $lote->lote }}" @selected(request('lote') === $lote->lote)>{{ \Carbon\Carbon::parse($lote->data)->format('d/m/Y H:i:s') }} — {{ substr($lote->lote, 0, 8) }}</option>@endforeach
            </select></div>
            <div class="col-md-4"><label for="busca">Nome ou e-mail</label><input id="busca" name="busca" class="form-control" value="{{ request('busca') }}" maxlength="255"></div>
            <div class="col-md-3"><label for="estado">Situação</label><select id="estado" name="estado" class="form-select">
                @foreach (['' => 'Todas', 'pendente' => 'Pendentes', 'enviado' => 'Enviados', 'falhou' => 'Com falha'] as $valor => $texto)<option value="{{ $valor }}" @selected(request('estado', '') === $valor)>{{ $texto }}</option>@endforeach
            </select></div>
        </div>
        <div class="mt-3"><button class="btn btn-primary">Buscar</button> <a class="btn btn-outline-secondary" href="{{ route('coord.acompanharCertificados', $certificado) }}">Limpar filtros</a></div>
    </form>
    <p class="small text-muted">“Enviado” significa aceito pelo serviço de e-mail; não confirma entrega ou leitura. Os totais consideram o lote selecionado. Pendências antigas podem indicar worker parado ou interrompido.</p>
    @if ($pendentes > 0)<p class="small text-muted">Atualização automática a cada 15 segundos enquanto houver pendências. Pausa ao editar os filtros.</p>@endif
    @php
        $rotulos = ['pendente' => 'Aguardando', 'gerando' => 'Preparando', 'gerado' => 'Preparado', 'enviando' => 'Enviando', 'aguardando' => 'Nova tentativa', 'enviado' => 'Enviado', 'falhou' => 'Falhou'];
    @endphp
    <div class="table-responsive"><table class="table table-striped bg-white">
        <thead><tr><th>Destinatário</th><th>Solicitação</th><th>Geração</th><th>E-mail</th><th>Tentativas de envio</th><th>Detalhes</th></tr></thead>
        <tbody>@forelse ($registros as $registro)
        <tr>
            <td>{{ $registro->nome ?: 'Destinatário #'.$registro->destinatario_id }}<br><small>{{ $registro->email }}</small></td>
            <td>{{ \Carbon\Carbon::parse($registro->created_at)->format('d/m/Y H:i:s') }}<br><small>{{ substr($registro->lote, 0, 8) }}</small></td>
            @foreach (['geracao' => 'gerado_em', 'envio' => 'enviado_em'] as $campo => $data)
            <td><span class="badge {{ $registro->$campo === 'falhou' ? 'bg-danger' : (in_array($registro->$campo, ['gerado', 'enviado']) ? 'bg-success' : 'bg-secondary') }}">{{ $rotulos[$registro->$campo] ?? $registro->$campo }}</span>
                @if($registro->$data)<br><small>{{ \Carbon\Carbon::parse($registro->$data)->format('d/m/Y H:i:s') }}</small>@endif
            </td>@endforeach
            <td>{{ $registro->tentativas }}</td><td>{{ $registro->erro ?: '—' }}</td>
        </tr>
        @empty<tr><td colspan="6" class="text-center py-4">Nenhum processamento encontrado.</td></tr>@endforelse</tbody>
    </table></div>
    {{ $registros->links() }}
</div>
@if ($pendentes > 0)
<script>
document.addEventListener('DOMContentLoaded', function () {
    let editando = false;
    const form = document.getElementById('filtros-acompanhamento');
    form.addEventListener('input', () => editando = true);
    form.addEventListener('change', () => editando = true);
    setInterval(() => { if (!editando && !document.hidden && !form.contains(document.activeElement)) location.reload(); }, 15000);
});
</script>
@endif
@endsection
