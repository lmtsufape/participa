
@extends('layouts.app')

@section('content')
<div class="container py-4"
     x-data="emissaoCertificados({{ $evento->id }}, {{ \App\Enums\TipoCertificado::Credenciado->value }})">

    <x-ui.content-header
        title="Emitir certificados"
        description="Selecione os destinatários e configure a emissão dos certificados do evento."
    />

    <form action="{{ route('coord.enviarCertificado') }}"
          method="POST">

        @csrf
        <input type="hidden" name="eventoId" value="{{ $evento->id }}">

        <section class="card border-0 shadow-sm mb-4">
            <div class="card-body p-4">

                <h5 class="fw-semibold mb-1">
                    1. Destinatários
                </h5>
                <p class="text-muted small mb-4">
                    Escolha quem receberá os certificados.
                </p>

                <div class="row g-3">
                    <div class="col-12">
                        <label for="tipo" class="form-label">
                            Tipo de destinatário
                        </label>

                        <select id="tipo"
                                name="destinatario"
                                class="form-select @error('destinatario') is-invalid @enderror"
                                x-model="tipo"
                                x-on:change="alterarTipo()"
                                required>

                            <option value="">Selecione uma opção</option>

                            @foreach($destinatarios as $key => $destinatario)
                                <option value="{{ $key }}">
                                    {{ $destinatario }}
                                </option>
                            @endforeach
                        </select>

                        @error('destinatario')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-12" x-show="tipo === '8'" x-cloak>
                        <label for="comissao" class="form-label">
                            Comissão
                        </label>

                        <select id="comissao"
                                name="tipo_comissao_id"
                                class="form-select"
                                x-model="comissao"
                                x-on:change="carregar()"
                                :required="tipo === '8'">

                            <option value="">Selecione a comissão</option>

                            @foreach($evento->outrasComissoes as $comissao)
                                <option value="{{ $comissao->id }}">
                                    {{ $comissao->nome }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-12" x-show="tipo === '9'" x-cloak>
                        <label for="atividade" class="form-label">
                            Atividade
                        </label>

                        <select id="atividade"
                                name="atividade_id"
                                class="form-select"
                                x-model="atividade"
                                x-on:change="carregar()"
                                :required="tipo === '9'">

                            <option value="">Selecione uma atividade</option>
                            <option value="0">Todas as atividades</option>

                            @foreach($evento->atividade as $atividade)
                                <option value="{{ $atividade->id }}">
                                    {{ $atividade->titulo }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="border rounded-3 mt-4 overflow-hidden">
                    <div class="d-flex align-items-center justify-content-between
                                flex-wrap gap-2 p-3 bg-body-tertiary border-bottom">

                        <div>
                            <h6 class="fw-semibold mb-1">
                                Lista de destinatários
                            </h6>

                            <span class="text-muted small"
                                  x-text="`${selecionados} de ${linhas.length} selecionados`">
                            </span>
                        </div>

                        <div class="form-check mb-0"
                             x-show="linhas.length > 0 && tipo != credenciado">

                            <input class="form-check-input"
                                   type="checkbox"
                                   id="selecionarTodos"
                                   :checked="todosSelecionados"
                                   x-on:change="selecionarTodos($event.target.checked)">

                            <label class="form-check-label" for="selecionarTodos">
                                Selecionar todos
                            </label>
                        </div>
                    </div>

                    <div class="p-4 text-center text-muted"
                         x-show="carregando">
                        <div class="spinner-border spinner-border-sm me-2"
                             role="status"></div>
                        Carregando destinatários...
                    </div>

                    <div class="p-4 text-center text-danger"
                         x-show="erro && !carregando"
                         x-text="erro"></div>

                    <div class="p-4 text-center text-muted"
                         x-show="!carregando && !erro && linhas.length === 0">
                        <i class="bi bi-people fs-2 d-block mb-2"></i>
                        <span x-text="tipo
                            ? 'Nenhum destinatário encontrado.'
                            : 'Selecione um tipo de destinatário para continuar.'">
                        </span>
                    </div>

                    <div class="overflow-auto"
                         style="max-height: 350px"
                         x-show="!carregando && linhas.length > 0">

                        <template x-for="(linha, index) in linhas" :key="linha.key">
                            <div class="d-flex align-items-start gap-3 p-3 border-bottom">

                                <template x-if="tipo != credenciado">
                                    <input class="form-check-input mt-1"
                                           type="checkbox"
                                           x-model="linha.selected"
                                           :id="'destinatario-' + index">
                                </template>

                                <div class="flex-grow-1">
                                    <label class="fw-semibold d-block mb-1"
                                           :for="'destinatario-' + index"
                                           x-text="linha.nome"></label>

                                    <span class="text-muted small d-block"
                                          x-text="linha.email"></span>

                                    <span class="small d-block mt-1"
                                          x-show="linha.titulo"
                                          x-text="linha.titulo"></span>

                                    <span class="small text-muted"
                                          x-show="linha.parecer"
                                          x-text="linha.parecer"></span>
                                </div>

                                <template x-if="linha.selected && tipo != credenciado">
                                    <div>
                                        <input type="hidden"
                                               name="destinatarios[]"
                                               :value="linha.id">

                                        <template x-if="tipo === '1'">
                                            <input type="hidden"
                                                   name="trabalhos[]"
                                                   :value="linha.associadoId">
                                        </template>

                                        <template x-if="tipo === '6'">
                                            <input type="hidden"
                                                   name="palestras[]"
                                                   :value="linha.associadoId">
                                        </template>

                                        <template x-if="tipo === '9'">
                                            <input type="hidden"
                                                   name="atividades[]"
                                                   :value="linha.associadoId">
                                        </template>
                                    </div>
                                </template>
                            </div>
                        </template>
                    </div>
                </div>

                @error('destinatarios')
                    <div class="text-danger small mt-2">{{ $message }}</div>
                @enderror
            </div>
        </section>

        <section class="card border-0 shadow-sm mb-4">
            <div class="card-body p-4">

                <h5 class="fw-semibold mb-1">
                    2. Modelo do certificado
                </h5>

                <p class="text-muted small mb-4">
                    Selecione o modelo que será utilizado na emissão.
                </p>

                <div class="row g-3">
                    <template x-for="certificado in certificados"
                              :key="certificado.id">

                        <div class="col-12 col-sm-6 col-lg-4">
                            <label class="card h-100 overflow-hidden cursor-pointer"
                                   :class="certificadoSelecionado == certificado.id
                                       ? 'border-primary border-2'
                                       : 'border'">

                                <div class="bg-body-tertiary">
                                    <img :src="'/storage/' + certificado.caminho"
                                         :alt="certificado.nome"
                                         class="w-100 object-fit-contain"
                                         style="height: 160px;">
                                </div>

                                <div class="card-body">
                                    <div class="form-check">
                                        <input class="form-check-input"
                                               type="radio"
                                               name="certificado"
                                               :value="certificado.id"
                                               x-model="certificadoSelecionado">

                                        <span class="form-check-label fw-medium"
                                              x-text="certificado.nome"></span>
                                    </div>
                                </div>
                            </label>
                        </div>
                    </template>
                </div>

                <div class="text-center text-muted py-4"
                     x-show="!carregando && certificados.length === 0">
                    <i class="bi bi-file-earmark-image fs-2 d-block mb-2"></i>
                    Nenhum modelo de certificado disponível.
                </div>

                @error('certificado')
                    <div class="text-danger small mt-2">{{ $message }}</div>
                @enderror
            </div>
        </section>

        <section class="card border-0 shadow-sm mb-4">
            <div class="card-body p-4">

                <h5 class="fw-semibold mb-1">
                    3. Configurações de envio
                </h5>

                <p class="text-muted small mb-4">
                    Defina como os certificados serão enviados.
                </p>

                <div class="form-check">
                    <input class="form-check-input"
                           type="checkbox"
                           name="sem_anexo"
                           id="sem_anexo"
                           value="1">

                    <label class="form-check-label fw-medium"
                           for="sem_anexo">
                        Enviar sem arquivo em anexo
                    </label>

                    <div class="form-text">
                        Recomendado para envios em grande quantidade.
                    </div>
                </div>
            </div>
        </section>

        <div class="d-flex justify-content-end pb-4">
            <button type="submit"
                    class="btn btn-my-primary px-4 py-2 button-prevent-multiple-submits"
                    :disabled="carregando || !!erro ||
                               !certificadoSelecionado ||
                               (tipo != credenciado && selecionados === 0)">

                <i class="bi bi-send me-2"></i>
                Enviar certificados
            </button>
        </div>
    </form>
</div>
@endsection

<script>
    function emissaoCertificados(eventoId, credenciado) {
        return {
            eventoId,
            credenciado: String(credenciado),

            tipo: '',
            comissao: '',
            atividade: '',

            linhas: [],
            certificados: [],
            certificadoSelecionado: '',

            carregando: false,
            erro: null,
            controller: null,

            get selecionados() {
                return this.linhas.filter(linha => linha.selected).length;
            },

            get todosSelecionados() {
                return this.linhas.length > 0 &&
                    this.linhas.every(linha => linha.selected);
            },

            selecionarTodos(checked) {
                this.linhas.forEach(linha => {
                    linha.selected = checked;
                });
            },

            alterarTipo() {
                this.comissao = '';
                this.atividade = '';
                this.carregar();
            },

            async carregar() {
                if (this.controller) {
                    this.controller.abort();
                }

                this.linhas = [];
                this.certificados = [];
                this.certificadoSelecionado = '';
                this.erro = null;

                if (!this.tipo ||
                    (this.tipo === '8' && !this.comissao) ||
                    (this.tipo === '9' && this.atividade === '')) {
                    this.carregando = false;
                    return;
                }

                const controller = new AbortController();
                this.controller = controller;
                this.carregando = true;

                const parametros = new URLSearchParams({
                    destinatario: this.tipo,
                    eventoId: this.eventoId
                });

                if (this.tipo === '8') {
                    parametros.append('tipo_comissao_id', this.comissao);
                }

                if (this.tipo === '9') {
                    parametros.append('atividade', this.atividade);
                }

                try {
                    const response = await fetch(
                        `ajax-listar-destinatarios?${parametros}`,
                        {
                            signal: controller.signal,
                            headers: {
                                'Accept': 'application/json'
                            }
                        }
                    );

                    if (!response.ok) {
                        throw new Error('Não foi possível carregar os dados.');
                    }

                    const data = await response.json();

                    if (controller.signal.aborted) return;

                    this.certificados = data.certificados ?? [];

                    const destinatarios = data.destinatarios ?? [];

                    this.linhas = destinatarios.map((destinatario, index) => {
                        let associado = null;

                        if (this.tipo === '1') {
                            associado = data.trabalhos?.[index];
                        } else if (this.tipo === '6') {
                            associado = data.palestras?.[index];
                        } else if (this.tipo === '9') {
                            associado = data.atividades?.[index];
                        }

                        return {
                            key: `${this.tipo}-${index}-${destinatario.id}`,
                            id: destinatario.id,
                            nome: destinatario.name ?? destinatario.nome ?? '',
                            email: destinatario.email ?? '',
                            titulo: associado?.titulo ?? '',
                            associadoId: associado?.id ?? '',
                            parecer: this.tipo === '1' && associado?.parecer_final != null
                                ? (associado.parecer_final == true
                                    ? 'Aprovado'
                                    : 'Reprovado')
                                : '',
                            selected: false
                        };
                    });

                } catch (error) {
                    if (error.name !== 'AbortError') {
                        this.erro = error.message;
                    }
                } finally {
                    if (this.controller === controller) {
                        this.carregando = false;
                        this.controller = null;
                    }
                }
            }
        };
    }
</script>
