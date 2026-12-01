@props(['assinatura'])

<article class="participa-card">

    {{-- Cabeçalho --}}
    <div class="participa-card__header">

        <div class="participa-card__icon">
            <i class="bi bi-vector-pen"></i>
        </div>

        <div class="participa-card__heading">

            <h3 class="participa-card__title mb-1">
                {{ $assinatura->nome }}
            </h3>

            @if ($assinatura->cargo)
                <p class="participa-card__subtitle">
                    {{ $assinatura->cargo }}
                </p>
            @endif

        </div>

    </div>

    {{-- Pré-visualização --}}
    <div class="participa-card__preview
                participa-card__preview--assinatura
                participa-card__preview--inset mb-3">

        @if ($assinatura->caminho)

            <div class="bg-white rounded-3 h-100 p-2">

                <img
                    src="{{ asset('storage/' . $assinatura->caminho) }}"
                    alt="Assinatura de {{ $assinatura->nome }}"
                    class="participa-card__image"
                    loading="lazy"
                >

            </div>

        @else

            <div class="participa-card__placeholder">
                <i class="bi bi-vector-pen"></i>
            </div>

        @endif

    </div>

    {{-- Rodapé --}}
    <div class="participa-card__footer">

        <div class="participa-card__actions">

            {{-- Editar assinatura --}}
            <a
                href="{{ route('coord.editarAssinatura', [
                    'eventoId' => $assinatura->evento_id,
                    'id' => $assinatura->id,
                ]) }}"
                class="btn btn-sm btn-my-primary rounded-3 flex-grow-1"
            >
                <i class="bi bi-pencil-square"></i>
                <span>Editar assinatura</span>
            </a>

            {{-- Excluir assinatura --}}
            <button
                type="button"
                class="btn btn-sm btn-outline-danger rounded-3"
                data-bs-toggle="modal"
                data-bs-target="#modalStaticDeletarAssinatura_{{ $assinatura->id }}"
            >
                <i class="bi bi-trash3"></i>
                <span>Excluir</span>
            </button>

        </div>

    </div>

</article>
