@extends('layouts.app')

@section('sidebar')
@endsection

@section('content')

    <div class="container">
        <x-ui.content-header
            title="Assinaturas"
            description="Gerencie as assinaturas utilizadas na emissão dos certificados do evento."
            :href="route('coord.cadastrarAssinatura', [
                'eventoId' => $evento->id,
            ])"
            button-text="Nova assinatura"
        />

        <div class="row g-3">
            @forelse ($assinaturas as $assinatura)
                @can('isCoordenadorOrCoordenadorDasComissoes', $evento)
                    <div class="col-12 col-md-6 col-xl-4">

                        <x-assinatura-card
                            :assinatura="$assinatura"
                        />

                    </div>
                @endcan

            @empty
                <div class="col-12">

                    <div class="bg-white border rounded-3 text-center py-5 px-3">

                        <div class="d-inline-flex align-items-center
                                    justify-content-center rounded-circle
                                    bg-light p-4 mb-3">

                            <i class="bi bi-vector-pen fs-2"
                            style="color: #123f4d;"
                            aria-hidden="true"></i>

                        </div>

                        <h5 class="fw-semibold mb-2">
                            Nenhuma assinatura cadastrada
                        </h5>

                        <p class="text-muted small mb-0">
                            As assinaturas cadastradas para este
                            evento serão exibidas aqui.
                        </p>

                    </div>

                </div>
            @endforelse
        </div>
    </div>

@endsection


<!-- Modal deletar assinatura -->
@foreach($assinaturas as $assinatura)
    <div class="modal fade" id="modalStaticDeletarAssinatura_{{$assinatura->id}}" tabindex="-1" role="dialog" aria-labelledby="staticBackdropLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="modal-header" style="background-color: #114048ff; color: white;">
                    <h5 class="modal-title" id="exampleModalCenterTitle">Deletar assinatura</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <form id="deletar-assinatura-form-{{$assinatura->id}}" method="POST" action="{{route('coord.assinatura.destroy', $assinatura->id)}}">
                        @csrf
                        Tem certeza que deseja deletar a assinatura de {{$assinatura->nome}}?
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-danger" form="deletar-assinatura-form-{{$assinatura->id}}">Sim</button>
                </div>
            </div>
        </div>
    </div>
@endforeach
