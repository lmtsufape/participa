@extends('layouts.app')

@section('sidebar')
@endsection

@section('content')

<div class="container">
    <x-ui.content-header
        title="Certificados"
        description="Gerencie os modelos e as emissões de certificados do evento."
        :href="route('coord.cadastrarCertificado', [
            'eventoId' => $evento->id,
        ])"
        button-text="Novo certificado"
    />

    <div class="row g-3">
        @forelse ($certificados as $certificado)
            @can('isCoordenadorOrCoordenadorDasComissoes', $evento)
                <div class="col-12 col-md-6 col-xl-4">
                    <x-certificado-card
                        :certificado="$certificado"
                    />
                </div>
            @endcan
        @empty
            <div class="col-12">

                <div class="bg-white border rounded-3 text-center py-5 px-3">

                    <div class="d-inline-flex align-items-center
                                justify-content-center rounded-circle
                                bg-light p-4 mb-3">

                        <i class="bi bi-file-earmark-medical fs-2"
                        style="color: #123f4d;"
                        aria-hidden="true"></i>

                    </div>

                    <h5 class="fw-semibold mb-2">
                        Nenhum certificado cadastrado
                    </h5>

                    <p class="text-muted small mb-0">
                        Os modelos de certificados cadastrados para
                        este evento serão exibidos aqui.
                    </p>

                </div>

            </div>
        @endforelse
    </div>
</div>

@endsection

<!-- Modal deletar e duplicar certificado -->
@foreach($certificados as $certificado)
    <div class="modal fade" id="modalStaticDeletarCertificado_{{$certificado->id}}" tabindex="-1" role="dialog" aria-labelledby="staticBackdropLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="modal-header" style="background-color: #114048ff; color: white;">
                    <h5 class="modal-title" id="exampleModalCenterTitle">Deletar certificado</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <form id="deletar-certificado-form-{{$certificado->id}}" method="POST" action="{{route('coord.certificado.destroy', $certificado->id)}}">
                        @csrf
                        Tem certeza que deseja deletar o certificado de {{$certificado->nome}}?
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-danger" form="deletar-certificado-form-{{$certificado->id}}">Sim</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="modalStaticDuplicarCertificado_{{$certificado->id}}" tabindex="-1" role="dialog" aria-labelledby="staticBackdropLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="modal-header" style="background-color: #114048ff; color: white;">
                    <h5 class="modal-title" id="exampleModalCenterTitle">Duplicar certificado</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <form id="duplicar-certificado-form-{{$certificado->id}}" method="POST" action="{{route('coord.certificado.duplicar', $certificado->id)}}">
                        @csrf
                        <div class="form-group">
                            <label for="nome">Nome do certificado <span style="color: red">*</span> </label>
                            <input type="text" name="nome" required class="form-control" id="nome">
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" form="duplicar-certificado-form-{{$certificado->id}}">Salvar</button>
                </div>
            </div>
        </div>
    </div>
@endforeach

