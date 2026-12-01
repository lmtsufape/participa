@props(['certificado'])

<article class="participa-card">

    {{-- Cabeçalho --}}
    <div class="participa-card__header">

        <div class="participa-card__icon">
            <i class="bi bi-award"></i>
        </div>

        <div class="participa-card__heading">

            <h3 class="participa-card__title mb-1">
                {{ $certificado->nome }}
            </h3>

            <p class="participa-card__subtitle">
                Modelo de certificado
            </p>

        </div>

        {{-- Menu de ações --}}
        <div class="dropdown">

            <button
                type="button"
                class="participa-card__menu-toggle"
                data-bs-toggle="dropdown"
                aria-expanded="false"
                aria-label="Mais ações"
                title="Mais ações"
            >
                <i class="bi bi-three-dots-vertical"></i>
            </button>

            <ul class="dropdown-menu dropdown-menu-end">

                <li>
                    <a
                        href="{{ route('coord.modeloCertificado', $certificado->id) }}"
                        class="dropdown-item"
                    >
                        <i class="bi bi-arrow-repeat"></i>
                        Atualizar modelo
                    </a>
                </li>

                <li>
                    <button
                        type="button"
                        class="dropdown-item"
                        data-bs-toggle="modal"
                        data-bs-target="#modalStaticDuplicarCertificado_{{ $certificado->id }}"
                    >
                        <i class="bi bi-files"></i>
                        Duplicar certificado
                    </button>
                </li>

                <li>
                    <hr class="dropdown-divider">
                </li>

                <li>
                    <button
                        type="button"
                        class="dropdown-item text-danger"
                        data-bs-toggle="modal"
                        data-bs-target="#modalStaticDeletarCertificado_{{ $certificado->id }}"
                    >
                        <i class="bi bi-trash3"></i>
                        Excluir certificado
                    </button>
                </li>

            </ul>

        </div>

    </div>

    {{-- Pré-visualização --}}
    <div class="participa-card__preview
                participa-card__preview--certificado
                participa-card__preview--inset">

        @if ($certificado->caminho)
            <img
                src="{{ asset('storage/' . $certificado->caminho) }}"
                alt="Modelo do certificado {{ $certificado->nome }}"
                class="participa-card__image"
                loading="lazy"
            >
        @else
            <div class="participa-card__placeholder">
                <i class="bi bi-award"></i>
            </div>
        @endif

    </div>

    {{-- Informações --}}
    <div class="participa-card__body">

        <div class="participa-card__meta
                    justify-content-between mb-0">

            @if ($certificado->data)
                <div class="participa-card__meta-item">

                    <i class="bi bi-calendar3"></i>

                    <span>
                        {{ \Illuminate\Support\Carbon::parse(
                            $certificado->data
                        )->format('d/m/Y') }}
                    </span>

                </div>
            @endif

            <div class="participa-card__meta-item">

                <i class="bi {{ $certificado->verso
                    ? 'bi-files'
                    : 'bi-file-earmark' }}"></i>

                <span>
                    {{ $certificado->verso
                        ? 'Frente e verso'
                        : 'Apenas frente' }}
                </span>

            </div>

        </div>

    </div>

    {{-- Rodapé --}}
    <div class="participa-card__footer">

        <div class="participa-card__actions
                    participa-card__actions--expanded">

            <a
                href="{{ route('coord.listarEmissoes', $certificado) }}"
                class="btn btn-sm btn-my-primary rounded-3"
            >
                <i class="bi bi-list-ul"></i>
                <span>Emissões</span>
            </a>

            <a
                href="{{ route('coord.editarCertificado', [
                    'eventoId' => $certificado->evento_id,
                    'id' => $certificado->id,
                ]) }}"
                class="btn btn-sm btn-outline-secondary rounded-3"
            >
                <i class="bi bi-pencil-square"></i>
                <span>Editar</span>
            </a>

        </div>

    </div>

</article>
