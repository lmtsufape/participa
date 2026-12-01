<?php

namespace App\Http\Controllers\Submissao;

use App\Enums\TipoCertificado;
use App\Http\Controllers\Controller;
use App\Http\Requests\CertificadoRequest;
use App\Http\Requests\UpdateCertificadoRequest;
use App\Mail\EmailCertificado;
use App\Mail\EmailCertificadoSemAnexo;
use App\Models\Inscricao\Inscricao;
use App\Models\Submissao\Assinatura;
use App\Models\Submissao\Atividade;
use App\Models\Submissao\Certificado;
use App\Models\Submissao\Evento;
use App\Models\Submissao\Medida;
use App\Models\Submissao\Palestra;
use App\Models\Submissao\Palestrante;
use App\Models\Submissao\TipoComissao;
use App\Models\Submissao\Trabalho;
use App\Models\Users\Coautor;
use App\Models\Users\Revisor;
use App\Models\Users\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\File;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use App\Jobs\EmitirCertificadoPorDestinatarioJob;
use Illuminate\Validation\Rule;

class CertificadoController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return Response
     */
    public function index(Request $request)
    {
        $evento = Evento::find($request->eventoId);
        $this->authorize('isCoordenadorOrCoordenadorDaComissaoOrganizadora', $evento);
        $certificados = Certificado::where('evento_id', $evento->id)->get();
        //dd($certificados);
        return view('coordenador.certificado.index', [
            'evento' => $evento,
            'certificados' => $certificados,
        ]);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return View
     *
     * @throws AuthorizationException
     */
    public function create(Request $request)
    {
        $evento = Evento::find($request->eventoId);
        $this->authorize('isCoordenadorOrCoordenadorDaComissaoOrganizadora', $evento);
        $assinaturas = Assinatura::where('evento_id', $evento->id)->get();
        $tipos = TipoCertificado::options();
        //dd($tipos[]);
        return view('coordenador.certificado.create', compact('evento', 'assinaturas', 'tipos'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return Response
     */
    public function store(CertificadoRequest $request)
    {
        $evento = Evento::find($request->eventoId);
        $this->authorize('isCoordenadorOrCoordenadorDaComissaoOrganizadora', $evento);
        $validated = $request->validated();
        $certificado = new Certificado();
        $certificado->setAtributes($validated);
        $certificado->evento_id = $evento->id;

        $imagem = $request->fotoCertificado;
        $path = 'certificados/'.$evento->id;
        $novo_caminho = $certificado->uploadArquivo($path, true, $imagem);
        $certificado->caminho = $novo_caminho;
        if ($certificado->has_imagem_verso) {
            $verso = $validated['imagem_verso'];
            $caminho_verso = $certificado->uploadArquivo($path, true, $verso);
            $certificado->imagem_verso = $caminho_verso;
        }
        $certificado->save();

        if (! $request->imagem_assinada) {
            foreach ($request->assinaturas as $assinatura_id) {
                $certificado->assinaturas()->attach(Assinatura::find($assinatura_id));
            }
        }

        return redirect(route('coord.listarCertificados', ['eventoId' => $evento->id]))->with(['success' => 'Certificado cadastrado com sucesso.']);
    }

    public function duplicar(Request $request, Certificado $certificado)
    {
        $evento = $certificado->evento;
        $this->authorize('isCoordenadorOrCoordenadorDaComissaoOrganizadora', $evento);
        $novo = $certificado->replicate();
        $novo->nome = $request->nome;
        $novo->save();
        $path = 'certificados/'.$evento->id;
        $imagem = Storage::disk('public')->path($novo->caminho);
        $novo_caminho = Storage::disk('public')->putFile($path, new File($imagem));
        $novo->caminho = $novo_caminho;
        if ($novo->has_imagem_verso) {
            $verso = Storage::disk('public')->path($novo->imagem_verso);
            $caminho_verso = Storage::disk('public')->putFile($path, new File($verso));
            $novo->imagem_verso = $caminho_verso;
        }
        if ($certificado->assinaturas()->exists()) {
            $novo->assinaturas()->saveMany($certificado->assinaturas);
        }
        $medidas = $certificado->medidas;
        $novas_medidas = collect();
        foreach ($medidas as $medida) {
            $novas_medidas->push($medida->replicate(['certificado_id']));
        }
        $novo->save();
        $novo->medidas()->saveMany($novas_medidas);

        return redirect(route('coord.listarCertificados', ['eventoId' => $evento->id]))->with(['success' => 'Certificado duplicado com sucesso.']);
    }

    /**
     * Display the specified resource.
     *
     * @return Response
     */
    public function show(Certificado $certificado)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return View
     */
    public function edit(Request $request, $id)
    {
        $evento = Evento::find($request->eventoId);
        $this->authorize('isCoordenadorOrCoordenadorDaComissaoOrganizadora', $evento);
        $certificado = Certificado::find($id);
        $assinaturas = Assinatura::where('evento_id', $evento->id)->get();
        $tipos = TipoCertificado::options();

        return view('coordenador.certificado.edit', compact('assinaturas', 'certificado', 'evento', 'tipos'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  int  $id
     * @return RedirectResponse
     *
     * @throws AuthorizationException
     */
    public function update(UpdateCertificadoRequest $request, $id)
    {
        $evento = Evento::find($request->eventoId);
        $this->authorize('isCoordenadorOrCoordenadorDaComissaoOrganizadora', $evento);
        $validatedData = $request->validated();
        $certificado = Certificado::find($id);
        $certificado->setAtributes($validatedData);

        if ($request->fotoCertificado != null) {
            $request->validate([
                'fotoCertificado' => 'required|file|mimes:png,jpeg,jpg|max:5120',
            ]);
            if (Storage::disk('public')->exists($certificado->caminho)) {
                Storage::disk('public')->delete($certificado->caminho);
            }

            $imagem = $request->fotoCertificado;
            $path = 'certificados/'.$evento->id;
            $novo_caminho = $certificado->uploadArquivo($path, true, $imagem);
            $certificado->caminho = $novo_caminho;
        }

        if ($request->imagem_verso != null || ! $validatedData['verso'] || ! $validatedData['has_imagem_verso']) {
            if ($certificado->imagem_verso != null && Storage::disk('public')->exists($certificado->imagem_verso)) {
                Storage::disk('public')->delete($certificado->imagem_verso);
            }
            $certificado->imagem_verso = null;
        }

        if ($request->imagem_verso != null) {
            $imagem = $request->imagem_verso;
            $path = 'certificados/'.$evento->id;
            $novo_caminho = $certificado->uploadArquivo($path, true, $imagem);
            $certificado->imagem_verso = $novo_caminho;
        }

        if (! $request->imagem_assinada) {
            foreach ($request->assinaturas as $assinatura_id) {
                if ($certificado->assinaturas()->where('assinatura_id', $assinatura_id)->first() == null) {
                    $certificado->assinaturas()->attach(Assinatura::find($assinatura_id));
                }
            }

            foreach ($certificado->assinaturas as $assinatura) {
                if (! (in_array($assinatura->id, $request->assinaturas))) {
                    $certificado->assinaturas()->detach($assinatura->id);
                }
            }
        }

        $certificado->update();

        return redirect(route('coord.listarCertificados', ['eventoId' => $evento->id]))->with(['success' => 'Certificado editado com sucesso.']);
    }

    public function salvarMedida(Request $request)
    {

        $certificado = Certificado::find($request->certificado_id);
        $evento = $certificado->evento;
        $this->authorize('isCoordenadorOrCoordenadorDaComissaoOrganizadora', $evento);
        $assinaturas = $certificado->assinaturas;
        $assinaturas_id = $assinaturas->pluck('id');
        $medida = Medida::firstOrNew(['certificado_id' => $certificado->id, 'tipo' => Medida::TIPO_ENUM['texto']]);
        $medida->x = $request['texto-x'];
        $medida->y = $request['texto-y'];
        $medida->largura = $request['texto-largura'];
        $medida->fontSize = intval($request['texto-fontSize']);
        $medida->save();

        $medida = Medida::firstOrNew(['certificado_id' => $certificado->id, 'tipo' => Medida::TIPO_ENUM['data']]);
        $medida->x = $request['data-x'];
        $medida->y = $request['data-y'];
        $medida->largura = $request['data-largura'];
        $medida->fontSize = intval($request['data-fontSize']);
        $medida->save();

        $medida = Medida::firstOrNew(['certificado_id' => $certificado->id, 'tipo' => Medida::TIPO_ENUM['hash']]);
        $medida->x = $request['hash-x'];
        $medida->y = $request['hash-y'];
        $medida->largura = $request['hash-largura'];
        $medida->fontSize = intval($request['hash-fontSize']);
        $medida->save();

        $medida = Medida::firstOrNew(['certificado_id' => $certificado->id, 'tipo' => Medida::TIPO_ENUM['emissao']]);
        $medida->x = $request['emissao-x'];
        $medida->y = $request['emissao-y'];
        $medida->largura = $request['emissao-largura'];
        $medida->fontSize = intval($request['emissao-fontSize']);
        $medida->save();

        $medida = Medida::firstOrNew(['certificado_id' => $certificado->id, 'tipo' => Medida::TIPO_ENUM['qrcode']]);
        $medida->x = $request['qrcode-x'];
        $medida->y = $request['qrcode-y'];
        $medida->largura = $request['qrcode-largura'];
        $medida->altura = intval($request['qrcode-altura']);
        $medida->save();

        $medida = Medida::firstOrNew(['certificado_id' => $certificado->id, 'tipo' => Medida::TIPO_ENUM['logo']]);
        $medida->x = $request['logo-x'];
        $medida->y = $request['logo-y'];
        $medida->largura = $request['logo-largura'];
        $medida->altura = intval($request['logo-altura']);
        $medida->save();

        if (! $certificado->imagem_assinada) {
            foreach ($assinaturas_id as $id) {
                $medida = Medida::firstOrNew(['certificado_id' => $certificado->id, 'tipo' => Medida::TIPO_ENUM['cargo_assinatura'], 'assinatura_id' => $id]);
                $medida->x = $request['cargo-x-'.$id];
                $medida->y = $request['cargo-y-'.$id];
                $medida->largura = $request['cargo-largura-'.$id];
                $medida->fontSize = intval($request['cargo-fontSize-'.$id]);
                $medida->save();

                $medida = Medida::firstOrNew(['certificado_id' => $certificado->id, 'tipo' => Medida::TIPO_ENUM['nome_assinatura'], 'assinatura_id' => $id]);
                $medida->x = $request['nome-x-'.$id];
                $medida->y = $request['nome-y-'.$id];
                $medida->largura = $request['nome-largura-'.$id];
                $medida->fontSize = intval($request['nome-fontSize-'.$id]);
                $medida->save();

                $medida = Medida::firstOrNew(['certificado_id' => $certificado->id, 'tipo' => Medida::TIPO_ENUM['imagem_assinatura'], 'assinatura_id' => $id]);
                $medida->x = $request['imagem-x-'.$id];
                $medida->y = $request['imagem-y-'.$id];
                $medida->largura = $request['imagem-largura-'.$id];
                $medida->altura = $request['imagem-altura-'.$id];
                $medida->save();

                $medida = Medida::firstOrNew(['certificado_id' => $certificado->id, 'tipo' => Medida::TIPO_ENUM['linha_assinatura'], 'assinatura_id' => $id]);
                $medida->x = $request['linha-x-'.$id];
                $medida->y = $request['linha-y-'.$id];
                $medida->largura = $request['linha-largura-'.$id];
                $medida->save();
            }
        }

        return redirect()->route('coord.listarCertificados', ['eventoId' => $certificado->evento->id]);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\Submissao\Certificado  $certificado
     * @return Response
     */
    public function destroy($id)
    {
        $certificado = Certificado::find($id);
        $evento = $certificado->evento;
        $this->authorize('isCoordenadorOrCoordenadorDaComissaoOrganizadora', $evento);
        if (Storage::disk('public')->exists($certificado->caminho)) {
            Storage::disk('public')->delete($certificado->caminho);
        }
        $certificado->delete();

        return redirect(route('coord.listarCertificados', ['eventoId' => $evento->id]))->with(['success' => 'Certificado deletado com sucesso.']);
    }

    public function modelo($id)
    {
        $certificado = Certificado::find($id);
        $medidas = $certificado->medidas()->with('assinatura')->get();
        $evento = $certificado->evento;
        $this->authorize('isCoordenadorOrCoordenadorDaComissaoOrganizadora', $evento);
        $dataHoje = $certificado->data->isoFormat('LL');

        return view('coordenador.certificado.modelo', compact('certificado', 'medidas', 'evento', 'dataHoje'));
    }

    public function previewCertificado($certificadoId, $destinatarioId, $trabalhoId)
    {
        $certificado = Certificado::find($certificadoId);
        $evento = $certificado->evento;
        $this->authorize('isCoordenadorOrCoordenadorDaComissaoOrganizadora', $evento);

        return $this->gerar_pdf_certificado($certificado, $destinatarioId, $trabalhoId, $evento);
    }

    public function visualizar_certificado_emitido($certificadoId, $destinatarioId, $trabalhoId)
    {
        $certificado = Certificado::withTrashed()
            ->where('id', $certificadoId)
            ->first();
        if (auth()->check() && auth()->user()->id != $destinatarioId) {
            return redirect()->back()->with('certificado', 'Você não possui autorização para ver este certificado');
        }
        $evento = $certificado->evento;

        return $this->gerar_pdf_certificado($certificado, $destinatarioId, $trabalhoId, $evento);
    }

    private function gerar_pdf_certificado($certificado, $destinatarioId, $trabalhoId, $evento)
    {
        $certificado_user = DB::table('certificado_user')->where([
            ['certificado_id', '=', $certificado->id],
            ['user_id', '=', $destinatarioId],
        ])->first();
        if (is_null($certificado_user)) {
            return redirect()->back()->with('certificado', 'Falha ao recuperar o certificado');
        }
        $validacao = $certificado_user->validacao;
        switch ($certificado->tipo) {
            case TipoCertificado::Apresentador:
                $validacao = DB::table('certificado_user')->where([
                    ['certificado_id', '=', $certificado->id],
                    ['user_id', '=', $destinatarioId],
                    ['trabalho_id', '=', $trabalhoId],
                ])->first()->validacao;
                break;
            case TipoCertificado::Palestrante:
                $validacao = DB::table('certificado_user')->where([
                    ['certificado_id', '=', $certificado->id],
                    ['user_id', '=', $destinatarioId],
                    ['palestra_id', '=', $trabalhoId],
                ])->first()->validacao;
                break;
            case TipoCertificado::OutrasComissoes:
                $validacao = DB::table('certificado_user')->where([
                    ['certificado_id', '=', $certificado->id],
                    ['user_id', '=', $destinatarioId],
                    ['comissao_id', '=', $trabalhoId],
                ])->first()->validacao;
                break;
            case TipoCertificado::InscritoAtividade:
                $validacao = DB::table('certificado_user')->where([
                    ['certificado_id', '=', $certificado->id],
                    ['user_id', '=', $destinatarioId],
                    ['atividade_id', '=', $trabalhoId],
                ])->first()->validacao;
                break;
            default:
                break;
        }

        $qrcode = base64_encode(QrCode::generate($validacao));

        switch ($certificado->tipo) {
            case TipoCertificado::Apresentador:
                $user = User::find($destinatarioId);
                $trabalho = Trabalho::find($trabalhoId);
                $coautores = $trabalho->coautors()->with('user')->get()->pluck('user.name')->join(', ', ' e ');
                $texto = $certificado->texto;
                if ($coautores != '') {
                    $texto = preg_replace('/%MSG_COAUTORES=(.*?)%/', '$1', $texto);
                } else {
                    $texto = preg_replace('/%MSG_COAUTORES=(.*?)%/', '', $texto);
                }
                $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', ['texto' => $texto, 'qrcode' => $qrcode, 'validacao' => $validacao, 'certificado' => $certificado, 'user' => $user, 'trabalho' => $trabalho, 'coautores' => $coautores, 'cargo' => 'Apresentador', 'evento' => $evento, 'dataHoje' => $certificado->data->isoFormat('LL'), 'now' => now()->isoFormat('LL')])->setPaper('a4', 'landscape');
                break;
            case TipoCertificado::ComissaoCientifica:
                $user = User::find($destinatarioId);
                $texto = $certificado->texto;
                $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', ['texto' => $texto, 'qrcode' => $qrcode, 'validacao' => $validacao, 'certificado' => $certificado, 'user' => $user, 'cargo' => 'Comissão Científica', 'evento' => $evento, 'dataHoje' => $certificado->data->isoFormat('LL'), 'now' => now()->isoFormat('LL')])->setPaper('a4', 'landscape');
                break;
            case TipoCertificado::ComissaoOrganizadora:
                $user = User::find($destinatarioId);
                $texto = $certificado->texto;
                $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', ['texto' => $texto, 'qrcode' => $qrcode, 'validacao' => $validacao, 'certificado' => $certificado, 'user' => $user, 'cargo' => 'Comissão Organizadora', 'evento' => $evento, 'dataHoje' => $certificado->data->isoFormat('LL'), 'now' => now()->isoFormat('LL')])->setPaper('a4', 'landscape');
            case TipoCertificado::Revisor:
                $user = User::find($destinatarioId);
                $texto = $certificado->texto;
                $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', ['texto' => $texto, 'qrcode' => $qrcode, 'validacao' => $validacao, 'certificado' => $certificado, 'user' => $user, 'cargo' => 'Revisor', 'evento' => $evento, 'dataHoje' => $certificado->data->isoFormat('LL'), 'now' => now()->isoFormat('LL')])->setPaper('a4', 'landscape');
                break;
            case TipoCertificado::Participante:
                $user = User::find($destinatarioId);
                $texto = $certificado->texto;
                $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', ['texto' => $texto, 'qrcode' => $qrcode, 'validacao' => $validacao, 'certificado' => $certificado, 'user' => $user, 'cargo' => 'Participante', 'evento' => $evento, 'dataHoje' => $certificado->data->isoFormat('LL'), 'now' => now()->isoFormat('LL')])->setPaper('a4', 'landscape');
            case TipoCertificado::Inscrito:
                $user = User::find($destinatarioId);
                $texto = $certificado->texto;
                $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', ['texto' => $texto, 'qrcode' => $qrcode, 'validacao' => $validacao, 'certificado' => $certificado, 'user' => $user, 'cargo' => 'Inscrito', 'evento' => $evento, 'dataHoje' => $certificado->data->isoFormat('LL'), 'now' => now()->isoFormat('LL')])->setPaper('a4', 'landscape');
                break;
            case TipoCertificado::Palestrante:
                $user = Palestrante::find($destinatarioId);
                $palestra = Palestra::find($trabalhoId);
                $texto = $certificado->texto;
                $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', ['texto' => $texto, 'qrcode' => $qrcode, 'validacao' => $validacao, 'certificado' => $certificado, 'user' => $user, 'palestra' => $palestra, 'cargo' => 'Expositor', 'evento' => $evento, 'dataHoje' => $certificado->data->isoFormat('LL'), 'now' => now()->isoFormat('LL')])->setPaper('a4', 'landscape');
                break;
            case TipoCertificado::CoordenadorComissaoCientifica:
                $user = User::find($destinatarioId);
                $trabalho = Trabalho::find($trabalhoId);
                $texto = $certificado->texto;
                $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', ['texto' => $texto, 'qrcode' => $qrcode, 'validacao' => $validacao, 'certificado' => $certificado, 'user' => $user, 'trabalho' => $trabalho, 'cargo' => 'Coordenador comissão científica', 'evento' => $evento, 'dataHoje' => $certificado->data->isoFormat('LL'), 'now' => now()->isoFormat('LL')])->setPaper('a4', 'landscape');
                break;
            case TipoCertificado::OutrasComissoes:
                $user = User::find($destinatarioId);
                $comissao = TipoComissao::find($trabalhoId);
                $texto = $certificado->texto;
                $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', ['texto' => $texto, 'qrcode' => $qrcode, 'validacao' => $validacao, 'certificado' => $certificado, 'user' => $user, 'comissao' => $comissao, 'cargo' => "membro da comissao {$comissao->nome}", 'evento' => $evento, 'dataHoje' => $certificado->data->isoFormat('LL'), 'now' => now()->isoFormat('LL')])->setPaper('a4', 'landscape');
                break;
            case TipoCertificado::InscritoAtividade:
                $user = User::find($destinatarioId);
                $atividade = Atividade::find($trabalhoId);
                $texto = $certificado->texto;
                $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', ['texto' => $texto, 'qrcode' => $qrcode, 'validacao' => $validacao, 'certificado' => $certificado, 'user' => $user, 'atividade' => $atividade, 'cargo' => "inscrito na atividade {$atividade->titulo}", 'evento' => $evento, 'dataHoje' => $certificado->data->isoFormat('LL'), 'now' => now()->isoFormat('LL')])->setPaper('a4', 'landscape');
                break;
        }

        return $pdf->stream('preview.pdf');
    }

    public function get_string_between($string, $start, $end)
    {
        $ini = strpos($string, $start);
        if ($ini == 0) {
            return '';
        }
        $ini += strlen($start);
        $len = strpos($string, $end, $ini) - $ini;

        return substr($string, $ini, $len);
    }

    public function emitir(Request $request)
    {
        $evento = Evento::find($request->eventoId);
        $this->authorize('isCoordenadorOrCoordenadorDaComissaoOrganizadora', $evento);
        $certificados = Certificado::where('evento_id', $evento->id)->get();
        $destinatarios = TipoCertificado::options();
        return view('coordenador.certificado.emissao', [
            'evento' => $evento,
            'certificados' => $certificados,
            'destinatarios' => $destinatarios,
        ]);
    }

    public function ajaxDestinatarios(Request $request)
    {
        $request->validate([
            'eventoId' => ['required', 'integer', 'exists:eventos,id'],
            'destinatario' => ['required', Rule::enum(TipoCertificado::class)],
            'tipo_comissao_id' => [
                'required_if:destinatario,' . TipoCertificado::OutrasComissoes->value,
                'nullable',
                'integer',
            ],
            'atividade' => [
                'required_if:destinatario,' . TipoCertificado::InscritoAtividade->value,
                'nullable',
                'integer',
                'min:0',
            ],
        ]);

        $evento = Evento::findOrFail($request->eventoId);
        $tipo = TipoCertificado::from((int) $request->destinatario);

        $destinatarios = collect();
        $trabalhos = collect();
        $palestras = collect();
        $atividades = collect();
        $comissao = null;

        switch ($tipo) {
            case TipoCertificado::Apresentador:

                $trab = Trabalho::query()
                    ->select('trabalhos.*')
                    ->join('users', 'trabalhos.autorId', '=', 'users.id')
                    ->where('trabalhos.eventoId', $evento->id)
                    ->with(['autor', 'coautors.user'])
                    ->orderBy('users.name')
                    ->get();

                foreach ($trab as $trabalho) {
                    if ($trabalho->autor) {
                        $destinatarios->push($trabalho->autor);
                        $trabalhos->push($trabalho);
                    }

                    foreach ($trabalho->coautors as $coautor) {
                        if ($coautor->user) {
                            $destinatarios->push($coautor->user);
                            $trabalhos->push($trabalho);
                        }
                    }
                }

                break;

            case TipoCertificado::ComissaoCientifica:
            case TipoCertificado::CoordenadorComissaoCientifica:

                $destinatarios = User::query()
                    ->join(
                        'comissao_cientifica_eventos',
                        'users.id',
                        '=',
                        'comissao_cientifica_eventos.user_id'
                    )
                    ->where('comissao_cientifica_eventos.evento_id', $evento->id)
                    ->select('users.*')
                    ->distinct()
                    ->orderBy('users.name')
                    ->get();

                break;

            case TipoCertificado::ComissaoOrganizadora:

                $destinatarios = User::query()
                    ->join(
                        'comissao_organizadora_eventos',
                        'users.id',
                        '=',
                        'comissao_organizadora_eventos.user_id'
                    )
                    ->where('comissao_organizadora_eventos.evento_id', $evento->id)
                    ->select('users.*')
                    ->distinct()
                    ->orderBy('users.name')
                    ->get();

                break;

            case TipoCertificado::Revisor:

                $destinatarios = User::query()
                    ->join('revisors', 'users.id', '=', 'revisors.user_id')
                    ->where('revisors.evento_id', $evento->id)
                    ->select('users.*')
                    ->distinct()
                    ->orderBy('users.name')
                    ->get();

                break;

            case TipoCertificado::Participante:

                $autores = Trabalho::query()
                    ->where('eventoId', $evento->id)
                    ->with('autor')
                    ->get()
                    ->pluck('autor');

                $cientifica = $evento->usuariosDaComissao;

                $organizadora = $evento->usuariosDaComissaoOrganizadora;

                $revisores = Revisor::query()
                    ->where('evento_id', $evento->id)
                    ->with('user')
                    ->get()
                    ->pluck('user');

                $coautores = Coautor::query()
                    ->where('eventos_id', $evento->id)
                    ->with('user')
                    ->get()
                    ->pluck('user');

                $inscritos = Inscricao::query()
                    ->where('evento_id', $evento->id)
                    ->with('user')
                    ->get()
                    ->pluck('user');

                $destinatarios = collect()
                    ->concat($autores)
                    ->concat($cientifica)
                    ->concat($organizadora)
                    ->concat($revisores)
                    ->concat($coautores)
                    ->concat($inscritos)
                    ->filter()
                    ->unique('id')
                    ->sortBy('name')
                    ->values();

                break;

            case TipoCertificado::Inscrito:

                $destinatarios = Inscricao::query()
                    ->where('evento_id', $evento->id)
                    ->with('user')
                    ->get()
                    ->pluck('user')
                    ->filter()
                    ->sortBy('name')
                    ->values();

                break;

            case TipoCertificado::Credenciado:

                $destinatarios = Inscricao::query()
                    ->where('evento_id', $evento->id)
                    ->where('finalizada', true)
                    ->where('is_presente', true)
                    ->with('user')
                    ->get()
                    ->pluck('user')
                    ->filter()
                    ->sortBy('name')
                    ->values();

                break;

            case TipoCertificado::Palestrante:

                $palestrantes = $evento->palestrantes()
                    ->with('palestra')
                    ->orderBy('nome')
                    ->get();

                foreach ($palestrantes as $palestrante) {
                    if ($palestrante->palestra) {
                        $destinatarios->push($palestrante);
                        $palestras->push($palestrante->palestra);
                    }
                }

                break;

            case TipoCertificado::OutrasComissoes:

                $comissao = $evento->outrasComissoes()
                    ->whereKey($request->tipo_comissao_id)
                    ->firstOrFail();

                $destinatarios = $comissao->membros()
                    ->orderBy('name')
                    ->get();

                break;

            case TipoCertificado::InscritoAtividade:

                $ativ = Atividade::query()
                    ->where('eventoId', $evento->id)
                    ->when(
                        (int) $request->atividade !== 0,
                        fn ($query) => $query->whereKey($request->atividade)
                    )
                    ->with([
                        'users' => fn ($query) => $query->orderBy('name')
                    ])
                    ->orderBy('titulo')
                    ->get();

                foreach ($ativ as $atividade) {
                    foreach ($atividade->users as $destinatario) {
                        $destinatarios->push($destinatario);
                        $atividades->push($atividade);
                    }
                }

                break;

            default:
                return response()->json([
                    'success' => false,
                    'message' => 'Tipo de destinatário inválido.',
                ], 422);
        }

        $tipoCertificado = $tipo === TipoCertificado::Credenciado
            ? TipoCertificado::Participante
            : $tipo;

        $certificados = Certificado::query()
            ->where('evento_id', $evento->id)
            ->where('tipo', $tipoCertificado->value)
            ->when(
                $tipo === TipoCertificado::OutrasComissoes,
                fn ($query) => $query->where(
                    'tipo_comissao_id',
                    $request->tipo_comissao_id
                )
            )
            ->when(
                $tipo === TipoCertificado::InscritoAtividade,
                function ($query) use ($request) {
                    if ((int) $request->atividade === 0) {
                        $query->whereNull('atividade_id');
                    } else {
                        $query->where('atividade_id', $request->atividade);
                    }
                }
            )
            ->get(['id', 'nome', 'caminho']);

        return response()->json([
            'success' => true,

            'destinatarios' => $destinatarios
                ->map(fn ($destinatario) => [
                    'id' => $destinatario->id,
                    'name' => $destinatario->name ?? $destinatario->nome,
                    'nome' => $destinatario->nome ?? $destinatario->name,
                    'email' => $destinatario->email,
                ])
                ->values(),

            'trabalhos' => $trabalhos
                ->map(fn ($trabalho) => [
                    'id' => $trabalho->id,
                    'titulo' => $trabalho->titulo,
                    'parecer_final' => $trabalho->parecer_final,
                ])
                ->values(),

            'palestras' => $palestras
                ->map(fn ($palestra) => [
                    'id' => $palestra->id,
                    'titulo' => $palestra->titulo,
                ])
                ->values(),

            'atividades' => $atividades
                ->map(fn ($atividade) => [
                    'id' => $atividade->id,
                    'titulo' => $atividade->titulo,
                ])
                ->values(),

            'comissao' => $comissao
                ? $comissao->only(['id', 'nome'])
                : null,

            'certificados' => $certificados,
        ]);
    }

    public function enviarCertificacao(Request $request)
    {
        $request->validate([
            'certificado' => 'required',
            'destinatario' => ['required', Rule::enum(TipoCertificado::class)],
            ]);

        $evento = Evento::find($request->eventoId);
        $this->authorize('isCoordenadorOrCoordenadorDaComissaoOrganizadora', $evento);
        $certificado = Certificado::find($request->certificado);
        $tipo = $request->enum('destinatario', TipoCertificado::class);

        if ($certificado->medidas->count() == 0) {
            return redirect()->back()->with('error', 'Atualize o modelo do certificado antes de realizar emissões');
        }
        switch ($tipo) {
            case TipoCertificado::Apresentador:
                foreach ($request->destinatarios as $i => $destinarioId) {
                    $user = User::find($destinarioId);
                    $trabalho = Trabalho::find($request->trabalhos[$i]);

                    if ($request->boolean('sem_anexo')) {
                        Mail::to($user->email)->queue(new EmailCertificadoSemAnexo($user, 'apresentador de trabalho', $evento->nome, $request->destinatario, $certificado, $trabalho));
                    } else {
                        $hash = Hash::make($destinarioId);
                        $qrcode = base64_encode(QrCode::generate($hash));
                        $certificado->usuarios()->attach($destinarioId, ['validacao' => $hash, 'trabalho_id' => $request->trabalhos[$i]]);

                        $coautores = $trabalho->coautors()->with('user')->get()->pluck('user.name')->join(', ', ' e ');
                        $texto = $certificado->texto;
                        if ($coautores != '') {
                            $texto = preg_replace('/%MSG_COAUTORES=(.*?)%/', '$1', $texto);
                        } else {
                            $texto = preg_replace('/%MSG_COAUTORES=(.*?)%/', '', $texto);
                        }

                        $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', ['texto' => $texto, 'qrcode' => $qrcode, 'validacao' => $hash, 'certificado' => $certificado, 'user' => $user, 'trabalho' => $trabalho, 'coautores' => $coautores, 'cargo' => 'Apresentador', 'evento' => $evento, 'dataHoje' => $certificado->data->isoFormat('LL'), 'now' => now()->isoFormat('LL')])->setPaper('a4', 'landscape');
                        Mail::to($user->email)->queue(new EmailCertificado($user, 'apresentador de trabalho', $evento->nome, $pdf));
                    }
                }
                break;
            case TipoCertificado::ComissaoCientifica:
                foreach ($request->destinatarios as $i => $destinarioId) {
                    $user = User::find($destinarioId);

                    if ($request->boolean('sem_anexo')) {
                        Mail::to($user->email)->queue(new EmailCertificadoSemAnexo($user, 'membro da Comissão Científica', $evento->nome, $request->destinatario, $certificado));
                    } else {
                        $hash = Hash::make($destinarioId);
                        $qrcode = base64_encode(QrCode::generate($hash));
                        $certificado->usuarios()->attach($destinarioId, ['validacao' => $hash]);
                        $texto = $certificado->texto;

                        $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', ['texto' => $texto, 'qrcode' => $qrcode, 'validacao' => $hash, 'certificado' => $certificado, 'user' => $user, 'cargo' => 'Comissão Científica', 'evento' => $evento, 'dataHoje' => $certificado->data->isoFormat('LL'), 'now' => now()->isoFormat('LL')])->setPaper('a4', 'landscape');
                        Mail::to($user->email)->queue(new EmailCertificado($user, 'membro da Comissão Científica', $evento->nome, $pdf));
                    }
                }
                break;
            case TipoCertificado::ComissaoOrganizadora:
                foreach ($request->destinatarios as $i => $destinarioId) {
                    $user = User::find($destinarioId);

                    if ($request->boolean('sem_anexo')) {
                        Mail::to($user->email)->queue(new EmailCertificadoSemAnexo($user, 'membro da Comissão Organizadora', $evento->nome, $request->destinatario, $certificado));
                    } else {
                        $hash = Hash::make($destinarioId);
                        $qrcode = base64_encode(QrCode::generate($hash));
                        $certificado->usuarios()->attach($destinarioId, ['validacao' => $hash]);
                        $texto = $certificado->texto;

                        $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', ['texto' => $texto, 'qrcode' => $qrcode, 'validacao' => $hash, 'certificado' => $certificado, 'user' => $user, 'cargo' => 'Comissão Organizadora', 'evento' => $evento, 'dataHoje' => $certificado->data->isoFormat('LL'), 'now' => now()->isoFormat('LL')])->setPaper('a4', 'landscape');
                        Mail::to($user->email)->queue(new EmailCertificado($user, 'membro da Comissão Organizadora', $evento->nome, $pdf));
                    }
                }
                break;
            case TipoCertificado::Revisor:
                foreach ($request->destinatarios as $i => $destinarioId) {
                    $user = User::find($destinarioId);

                    if ($request->boolean('sem_anexo')) {
                        Mail::to($user->email)->queue(new EmailCertificadoSemAnexo($user, 'avaliador/a', $evento->nome, $request->destinatario, $certificado));
                    } else {
                        $hash = Hash::make($destinarioId);
                        $qrcode = base64_encode(QrCode::generate($hash));
                        $certificado->usuarios()->attach($destinarioId, ['validacao' => $hash]);
                        $texto = $certificado->texto;

                        $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', ['texto' => $texto, 'qrcode' => $qrcode, 'validacao' => $hash, 'certificado' => $certificado, 'user' => $user, 'cargo' => 'Revisor', 'evento' => $evento, 'dataHoje' => $certificado->data->isoFormat('LL'), 'now' => now()->isoFormat('LL')])->setPaper('a4', 'landscape');
                        Mail::to($user->email)->queue(new EmailCertificado($user, 'avaliador/a', $evento->nome, $pdf));
                    }
                }
                break;
            case TipoCertificado::Participante:
                foreach ($request->destinatarios as $i => $destinarioId) {
                    $user = User::find($destinarioId);

                    if ($request->boolean('sem_anexo')) {
                        Mail::to($user->email)->queue(new EmailCertificadoSemAnexo($user, 'participante', $evento->nome, $request->destinatario, $certificado));
                    } else {
                        $hash = Hash::make($destinarioId);
                        $qrcode = base64_encode(QrCode::generate($hash));
                        $certificado->usuarios()->attach($destinarioId, ['validacao' => $hash]);
                        $texto = $certificado->texto;

                        $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', ['texto' => $texto, 'qrcode' => $qrcode, 'validacao' => $hash, 'certificado' => $certificado, 'user' => $user, 'cargo' => 'Participante', 'evento' => $evento, 'dataHoje' => $certificado->data->isoFormat('LL'), 'now' => now()->isoFormat('LL')])->setPaper('a4', 'landscape');
                        Mail::to($user->email)->queue(new EmailCertificado($user, 'participante', $evento->nome, $pdf));
                    }
                }
                break;
            case TipoCertificado::Inscrito:
                foreach ($request->destinatarios as $i => $destinarioId) {
                    $user = User::find($destinarioId);

                    if ($request->boolean('sem_anexo')) {
                        Mail::to($user->email)->queue(new EmailCertificadoSemAnexo($user, 'inscrito', $evento->nome, $request->destinatario, $certificado));
                    } else {
                        $hash = Hash::make($destinarioId);
                        $qrcode = base64_encode(QrCode::generate($hash));
                        $certificado->usuarios()->attach($destinarioId, ['validacao' => $hash]);
                        $texto = $certificado->texto;

                        $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', ['texto' => $texto, 'qrcode' => $qrcode, 'validacao' => $hash, 'certificado' => $certificado, 'user' => $user, 'cargo' => 'inscrito', 'evento' => $evento, 'dataHoje' => $certificado->data->isoFormat('LL'), 'now' => now()->isoFormat('LL')])->setPaper('a4', 'landscape');
                        Mail::to($user->email)->queue(new EmailCertificado($user, 'inscrito', $evento->nome, $pdf));
                    }
                }
                break;
            case TipoCertificado::Palestrante:
                foreach ($request->destinatarios as $i => $destinarioId) {
                    $user = Palestrante::find($destinarioId);
                    $palestra = Palestra::find($request->palestras[$i]);

                    if ($request->boolean('sem_anexo')) {
                        Mail::to($user->email)->queue(new EmailCertificadoSemAnexo($user, 'palestrante', $evento->nome, $request->destinatario, $certificado, request_palestra_id: $request->palestras[$i]));
                    } else {
                        $hash = Hash::make($destinarioId);
                        $qrcode = base64_encode(QrCode::generate($hash));
                        $certificado->usuarios()->attach($destinarioId, ['validacao' => $hash, 'palestra_id' => $request->palestras[$i]]);
                        $texto = $certificado->texto;

                        $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', ['texto' => $texto, 'qrcode' => $qrcode, 'validacao' => $hash, 'certificado' => $certificado, 'user' => $user, 'palestra' => $palestra, 'cargo' => 'Expositor', 'evento' => $evento, 'dataHoje' => $certificado->data->isoFormat('LL'), 'now' => now()->isoFormat('LL')])->setPaper('a4', 'landscape');
                        Mail::to($user->email)->queue(new EmailCertificado($user, 'palestrante', $evento->nome, $pdf));
                    }
                }
                break;
            case TipoCertificado::CoordenadorComissaoCientifica:
                foreach ($request->destinatarios as $i => $destinarioId) {
                    $user = User::find($destinarioId);

                    if ($request->boolean('sem_anexo')) {
                        Mail::to($user->email)->queue(new EmailCertificadoSemAnexo($user, 'coordenador/a da comissão Científica', $evento->nome, $request->destinatario, $certificado));
                    } else {
                        $hash = Hash::make($destinarioId);
                        $qrcode = base64_encode(QrCode::generate($hash));
                        $certificado->usuarios()->attach($destinarioId, ['validacao' => $hash]);
                        $texto = $certificado->texto;

                        $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', ['texto' => $texto, 'qrcode' => $qrcode, 'validacao' => $hash, 'certificado' => $certificado, 'user' => $user, 'cargo' => 'Coordenador comissão científica', 'evento' => $evento, 'dataHoje' => $certificado->data->isoFormat('LL'), 'now' => now()->isoFormat('LL')])->setPaper('a4', 'landscape');
                        Mail::to($user->email)->queue(new EmailCertificado($user, 'coordenador/a da comissão Científica', $evento->nome, $pdf));
                    }
                }
                break;
            case TipoCertificado::OutrasComissoes:
                foreach ($request->destinatarios as $i => $destinarioId) {
                    $user = User::find($destinarioId);
                    $comissao = TipoComissao::find($request->tipo_comissao_id);

                    if ($request->boolean('sem_anexo')) {
                        Mail::to($user->email)->queue(new EmailCertificadoSemAnexo($user, "membro da comissão {$comissao->nome}", $evento->nome, $request->destinatario, $certificado, request_tipo_comissao_id: $request->tipo_comissao_id));
                    } else {
                        $hash = Hash::make($destinarioId);
                        $qrcode = base64_encode(QrCode::generate($hash));
                        $certificado->usuarios()->attach($destinarioId, ['validacao' => $hash, 'comissao_id' => $request->tipo_comissao_id]);
                        $texto = $certificado->texto;

                        $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', ['texto' => $texto, 'qrcode' => $qrcode, 'validacao' => $hash, 'certificado' => $certificado, 'user' => $user, 'cargo' => "membro da comissão {$comissao->nome}", 'evento' => $evento, 'comissao' => $comissao, 'dataHoje' => $certificado->data->isoFormat('LL'), 'now' => now()->isoFormat('LL')])->setPaper('a4', 'landscape');
                        Mail::to($user->email)->queue(new EmailCertificado($user, "membro da comissão {$comissao->nome}", $evento->nome, $pdf));
                    }
                }
                break;
            case TipoCertificado::InscritoAtividade:
                foreach ($request->destinatarios as $i => $destinarioId) {
                    $user = User::find($destinarioId);
                    $atividade = Atividade::find($request->atividades[$i]);

                    if ($request->boolean('sem_anexo')) {
                        Mail::to($user->email)->queue(new EmailCertificadoSemAnexo($user, "inscrito na atividade {$atividade->titulo}", $evento->nome, $request->destinatario, $certificado, request_atividade_id: $request->atividades[$i]));
                    } else {
                        $hash = Hash::make($destinarioId);
                        $qrcode = base64_encode(QrCode::generate($hash));
                        $certificado->usuarios()->attach($destinarioId, ['validacao' => $hash, 'atividade_id' => $request->atividades[$i]]);
                        $texto = $certificado->texto;

                        $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', ['texto' => $texto, 'qrcode' => $qrcode, 'validacao' => $hash, 'certificado' => $certificado, 'user' => $user, 'cargo' => "inscrito na atividade {$atividade->titulo}", 'evento' => $evento, 'atividade' => $atividade, 'dataHoje' => $certificado->data->isoFormat('LL'), 'now' => now()->isoFormat('LL')])->setPaper('a4', 'landscape');
                        Mail::to($user->email)->queue(new EmailCertificado($user, "inscrito na atividade {$atividade->titulo}", $evento->nome, $pdf));
                    }
                }
                break;
            default:
                return redirect()->back()->with(
                    'error',
                    'Tipo de certificado não suportado.'
                );
        }

        $destinatarioTipo = $request->destinatario;
        $semAnexo = $request->boolean('sem_anexo');
        $destinatariosIds = [];
        $trabalhoIds = [];
        $palestraIds = [];
        $comissaoId = null;
        $atividadeIds = [];

        $TIPO_CREDENCIADO = 11;

        if ($destinatarioTipo == $TIPO_CREDENCIADO) {

            $destinatariosIds = Inscricao::where('evento_id', $evento->id)
                                        ->where('finalizada', true)
                                        ->where('is_presente', true)
                                        ->pluck('user_id')
                                        ->toArray();

            $numDestinatarios = count($destinatariosIds);

            if ($numDestinatarios === 0) {
                return redirect()->back()->with('error', 'Nenhum credenciado encontrado para emissão.');
            }

            foreach ($destinatariosIds as $destinatario_id) {

                EmitirCertificadoPorDestinatarioJob::dispatch(
                    $destinatario_id,
                    'participante (credenciado)',
                    $certificado->id,
                    $evento->id,
                    $semAnexo,
                )->onQueue('geracao_de_certificados');
            }

            return redirect()->route('coord.emitirCertificado', ['eventoId' => $evento->id])
                ->with(['success' => "Processo de emissão de {$numDestinatarios} certificados iniciado em segundo plano (Jobs), respeitando o limite de e-mails."]);

        } else {

            $request->validate(['destinatarios' => 'required|array|min:1']);
            $destinatariosIds = $request->destinatarios;
            $numDestinatarios = count($destinatariosIds);

            $validacoes = collect($destinatariosIds)->map(function ($item) {
                return Hash::make($item . now()->timestamp . mt_rand());
            });

            if ($request->has('trabalhos')) $trabalhoIds = $request->trabalhos;
            if ($request->has('palestras')) $palestraIds = $request->palestras;
            if ($request->has('tipo_comissao_id')) $comissaoId = $request->tipo_comissao_id;
            if ($request->has('atividades')) $atividadeIds = $request->atividades;

            switch ($destinatarioTipo) {
                case TipoCertificado::Apresentador:
                    foreach ($destinatariosIds as $i => $destinarioId) {
                        $validacao = $validacoes[$i];
                        $url_validacao_direta = route('certificado.view', ['hash' => urlencode($validacao)], true);
                        $qrcode = base64_encode(QrCode::generate($url_validacao_direta));

                        $certificado->usuarios()->attach($destinarioId, ['validacao' => $validacao, 'trabalho_id' => $trabalhoIds[$i]]);

                        $user = User::find($destinarioId);

                        if (empty($user) || empty($user->email)) {
                            continue;
                        }

                        $trabalho = Trabalho::find($trabalhoIds[$i]);
                        $coautores = $trabalho->coautors()->with('user')->get()->pluck('user.name')->join(', ', ' e ');
                        $texto = $certificado->texto;
                        if ($coautores != '') {
                            $texto = preg_replace('/%MSG_COAUTORES=(.*?)%/', '$1', $texto);
                        } else {
                            $texto = preg_replace('/%MSG_COAUTORES=(.*?)%/', '', $texto);
                        }
                        if ($semAnexo) {
                            $link = route('certificado.view', urlencode($validacao));
                            Mail::to($user->email)->send(new EmailCertificadoSemAnexo($user, 'apresentador de trabalho', $evento->nome, $link));
                        } else {
                            $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', ['texto' => $texto, 'qrcode' => $qrcode, 'validacao' => $validacao, 'certificado' => $certificado, 'user' => $user, 'trabalho' => $trabalho, 'coautores' => $coautores, 'cargo' => 'Apresentador', 'evento' => $evento, 'dataHoje' => $certificado->data->isoFormat('LL'), 'now' => now()->isoFormat('LL')])->setPaper('a4', 'landscape');
                            Mail::to($user->email)->send(new EmailCertificado($user, 'apresentador de trabalho', $evento->nome, $pdf));
                        }
                    }
                    break;
                case TipoCertificado::ComissaoCientifica:
                case TipoCertificado::ComissaoOrganizadora:
                case TipoCertificado::Revisor:
                case TipoCertificado::Participante:
                case TipoCertificado::Inscrito:
                case TipoCertificado::CoordenadorComissaoCientifica:
                    $cargoLabels = [
                        TipoCertificado::ComissaoCientifica => 'membro da Comissão Científica',
                        TipoCertificado::ComissaoOrganizadora => 'membro da Comissão Organizadora',
                        TipoCertificado::Revisor => 'avaliador/a',
                        TipoCertificado::Participante => 'participante',
                        TipoCertificado::Inscrito => 'inscrito',
                        TipoCertificado::CoordenadorComissaoCientifica => 'coordenador/a da comissão Científica',
                    ];
                    $cargo_label = $cargoLabels[$destinatarioTipo] ?? 'usuário';

                    foreach ($destinatariosIds as $i => $destinarioId) {
                        $validacao = $validacoes[$i];
                        $url_validacao_direta = route('certificado.view', ['hash' => urlencode($validacao)], true);
                        $qrcode = base64_encode(QrCode::generate($url_validacao_direta));
                        $certificado->usuarios()->attach($destinarioId, ['validacao' => $validacao]);
                        $user = User::find($destinarioId);
                        $texto = $certificado->texto;

                        if ($semAnexo) {
                            $link = route('certificado.view', urlencode($validacao));
                            Mail::to($user->email)->send(new EmailCertificadoSemAnexo($user, $cargo_label, $evento->nome, $link));
                        } else {
                            $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', [
                                'texto' => $texto,
                                'qrcode' => $qrcode,
                                'validacao' => $validacao,
                                'certificado' => $certificado,
                                'user' => $user,
                                'cargo' => $cargo_label,
                                'evento' => $evento,
                                'dataHoje' => $certificado->data->isoFormat('LL'),
                                'now' => now()->isoFormat('LL')
                            ])->setPaper('a4', 'landscape');
                            Mail::to($user->email)->send(new EmailCertificado($user, $cargo_label, $evento->nome, $pdf));
                        }
                    }
                    break;
                case TipoCertificado::Palestrante:
                    foreach ($destinatariosIds as $i => $destinarioId) {
                        $validacao = $validacoes[$i];
                        $url_validacao_direta = route('certificado.view', ['hash' => urlencode($validacao)], true);
                        $qrcode = base64_encode(QrCode::generate($url_validacao_direta));
                        $certificado->usuarios()->attach($destinarioId, ['validacao' => $validacao, 'palestra_id' => $palestraIds[$i]]);
                        $user = Palestrante::find($destinarioId);
                        $palestra = Palestra::find($palestraIds[$i]);
                        $texto = $certificado->texto;
                        if ($semAnexo) {
                            $link = route('certificado.view', urlencode($validacao));
                            Mail::to($user->email)->send(new EmailCertificadoSemAnexo($user, 'palestrante', $evento->nome, $link));
                        } else {
                            $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', ['texto' => $texto, 'qrcode' => $qrcode, 'validacao' => $validacao, 'certificado' => $certificado, 'user' => $user, 'palestra' => $palestra, 'cargo' => 'Expositor', 'evento' => $evento, 'dataHoje' => $certificado->data->isoFormat('LL'), 'now' => now()->isoFormat('LL')])->setPaper('a4', 'landscape');
                            Mail::to($user->email)->send(new EmailCertificado($user, 'palestrante', $evento->nome, $pdf));
                        }
                    }
                    break;
                case TipoCertificado::OutrasComissoes:
                    foreach ($destinatariosIds as $i => $destinarioId) {
                        $validacao = $validacoes[$i];
                        $url_validacao_direta = route('certificado.view', ['hash' => urlencode($validacao)], true);
                        $qrcode = base64_encode(QrCode::generate($url_validacao_direta));
                        $certificado->usuarios()->attach($destinarioId, ['validacao' => $validacao, 'comissao_id' => $comissaoId]);
                        $user = User::find($destinarioId);
                        $comissao = TipoComissao::find($comissaoId);
                        $texto = $certificado->texto;
                        if ($semAnexo) {
                            $link = route('certificado.view', urlencode($validacao));
                            Mail::to($user->email)->send(new EmailCertificadoSemAnexo($user, "membro da comissão {$comissao->nome}", $evento->nome, $link));
                        } else {
                            $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', ['texto' => $texto, 'qrcode' => $qrcode, 'validacao' => $validacao, 'certificado' => $certificado, 'user' => $user, 'cargo' => "membro da comissão {$comissao->nome}", 'evento' => $evento, 'comissao' => $comissao, 'dataHoje' => $certificado->data->isoFormat('LL'), 'now' => now()->isoFormat('LL')])->setPaper('a4', 'landscape');
                            Mail::to($user->email)->send(new EmailCertificado($user, "membro da comissão {$comissao->nome}", $evento->nome, $pdf));
                        }
                    }
                    break;
                case TipoCertificado::InscritoAtividade:
                    foreach ($destinatariosIds as $i => $destinarioId) {
                        $validacao = $validacoes[$i];
                        $url_validacao_direta = route('certificado.view', ['hash' => urlencode($validacao)], true);
                        $qrcode = base64_encode(QrCode::generate($url_validacao_direta));
                        $certificado->usuarios()->attach($destinarioId, ['validacao' => $validacao, 'atividade_id' => $atividadeIds[$i]]);
                        $user = User::find($destinarioId);
                        $atividade = Atividade::find($atividadeIds[$i]);
                        $texto = $certificado->texto;
                        if ($semAnexo) {
                            $link = route('certificado.view', urlencode($validacao));
                            Mail::to($user->email)->send(new EmailCertificadoSemAnexo($user, "inscrito na atividade {$atividade->titulo}", $evento->nome, $link));
                        } else {
                            $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', ['texto' => $texto, 'qrcode' => $qrcode, 'validacao' => $validacao, 'certificado' => $certificado, 'user' => $user, 'cargo' => "inscrito na atividade {$atividade->titulo}", 'evento' => $evento, 'atividade' => $atividade, 'dataHoje' => $certificado->data->isoFormat('LL'), 'now' => now()->isoFormat('LL')])->setPaper('a4', 'landscape');
                            Mail::to($user->email)->send(new EmailCertificado($user, "inscrito na atividade {$atividade->titulo}", $evento->nome, $pdf));
                        }
                    }
                    break;
            }

            return redirect(route('coord.emitirCertificado', ['eventoId' => $evento->id]))->with(['success' => 'Certificados enviados com sucesso.']);
        }
    }

    public function listarEmissoes(Certificado $certificado)
    {
        $evento = $certificado->evento;
        $usuarios = $certificado->usuarios;
        $comissao = null;
        $palestras = null;
        $trabalhos = null;
        $atividades = null;
        $tipos = TipoCertificado::options();
        switch ($certificado->tipo) {
            case TipoCertificado::Apresentador:
                $trabalhos = Trabalho::find($certificado->usuarios->pluck('pivot.trabalho_id'));
                break;
            case TipoCertificado::InscritoAtividade:
                $atividades = Atividade::find($certificado->usuarios->pluck('pivot.atividade_id'));
                break;
            case TipoCertificado::Palestrante:
                $palestras = Palestra::find($certificado->usuarios->pluck('pivot.palestra_id'));
                $usuarios = $certificado->usuariosPalestrantes;
                break;
            case TipoCertificado::OutrasComissoes:
                $usuario = $certificado->usuarios->first();
                if ($usuario) {
                    $comissao = TipoComissao::find($usuario->pivot->comissao_id);
                }
                break;
            default:
                break;
        }

        return view('coordenador.certificado.emissoes', compact('evento', 'usuarios', 'certificado', 'comissao', 'palestras', 'trabalhos', 'tipos', 'atividades'));
    }

    public function validar(Request $request)
    {
        $hash = $request->input('hash') ?: $request->route('hash');

         if ($hash) {
            $hash_decodificado = urldecode($hash);
            $certificado_user = DB::table('certificado_user')->where([
                ['validacao', '=', urldecode($hash)],
                ['valido', '=', true],
            ])->first();

            if ($certificado_user) {
                return $this->gerar_pdf($certificado_user);
            } else {
                return redirect()->route('validarCertificado')->withErrors(['hash' => 'Código de validação não encontrado ou inválido.'])->withInput(['hash' => $hash_url]);
            }
        }

        if ($request->tipo == 'cpf_evento') {
            return $this->validarCertificadoPorCpf($request);
        }

        if ($request->tipo == 'nome') {
            return $this->validarCertificadoPorNome($request);
        }

        if($request->tipo == 'aceite'){
            $request->validate([
                'hash' => ['required','string','max:128'],
                'tipo' => ['required','in:certificado,aceite'],
            ]);

            $codigo = trim((string) $request->input('hash'));

            $norm = strtoupper(str_replace(['-', ' '], '', $codigo));

            if (!preg_match('/^[A-F0-9]{32}$/', $norm)) {
                return back()->withErrors(['hash' => 'Formato inválido.']);
            }

            $digest = hash('sha256', $norm);
            $trabalho = Trabalho::where('hash_codigo_aprovacao', $digest)->first();

            if (!$trabalho) {
                return back()->withErrors(['hash' => 'Código não encontrado.']);
            }

            return view('carta_de_aceite_sucesso_validacao', [
                'codigo' => $codigo,
                'trabalho' => $trabalho,
            ]);
        }

        if ($request->has('hash')) {
            $request->validate([
                'hash' => ['required','string','max:128'],
                'tipo' => ['required','in:certificado,aceite'],
            ]);

            $hash_form = trim($request->input('hash'));

            $certificado_users = DB::table('certificado_user')
                ->where('valido', true)
                ->get();

            $certificado_user = $certificado_users->filter(function ($item) use ($hash_form) {
                return Hash::check($hash_form, $item->validacao);
            })->first();

            return $this->gerar_pdf($certificado_user);
        }
        return $this->validarCertificadoForm();
    }

    public function validarCertificadoPorCpf(Request $request)
    {
        $request->validate([
            'cpf' => ['required', 'string', 'max:14'],
            'evento_id' => ['required', 'exists:eventos,id'],
        ], [
            'cpf.required' => 'O campo CPF é obrigatório.',
            'cpf.max' => 'O CPF deve ter no máximo 14 caracteres.',
            'evento_id.required' => 'O campo Evento é obrigatório.',
            'evento_id.exists' => 'O evento selecionado é inválido.',
        ]);

        // 1. Normaliza o CPF digitado (remove pontos, traços, etc.)
        $cpfNormalizado = preg_replace('/[^0-9]/', '', $request->cpf);

        // 2. Garante 11 dígitos para CPF (adiciona '0' inicial se for 10)
        if (strlen($cpfNormalizado) === 10) {
            $cpfNormalizado = '0' . $cpfNormalizado;
        }

        $user = null;

        if (strlen($cpfNormalizado) === 11) {
            // Opção 1: Formata o CPF para o padrão "XXX.XXX.XXX-XX" (SE O BANCO SALVA COM MÁSCARA)
            $cpfFormatadoParaBusca = substr($cpfNormalizado, 0, 3) . '.' .
                                    substr($cpfNormalizado, 3, 3) . '.' .
                                    substr($cpfNormalizado, 6, 3) . '-' .
                                    substr($cpfNormalizado, 9, 2);

            $user = User::where('cpf', $cpfFormatadoParaBusca)->first();

            // Opção 2 (Fallback): Tenta buscar pelo CPF sem máscara (SE O BANCO SALVA SÓ NÚMEROS)
            if (!$user) {
                $user = User::where('cpf', $cpfNormalizado)->first();
            }
        }

        // Opção 3 (Fallback): Tenta buscar pelo valor digitado exatamente como está (caso seja inválido ou CNPJ, embora não seja o foco)
        if (!$user) {
            $user = User::where('cpf', $request->cpf)->first();
        }

        if (!$user) {
            return back()->withErrors(['cpf_evento' => 'Usuário não encontrado com o CPF informado.'])->withInput();
        }

        // 4. Verifica a inscrição e presença
        $inscricao = Inscricao::where('user_id', $user->id)
                                ->where('evento_id', $request->evento_id)
                                ->where('finalizada', true)
                                ->where('is_presente', true)
                                ->first();

        if (!$inscricao) {
            return back()->withErrors(['cpf_evento' => 'O CPF não está registrado como presente e com inscrição finalizada neste evento.'])->withInput();
        }

        // 5. Busca certificados emitidos
        $certificadosTiposGerais = [TipoCertificado::Participante, TipoCertificado::Inscrito];

        $certificadosEmitidosCount = $user->certificados()
                                    ->whereHas('evento', fn($q) => $q->where('id', $request->evento_id))
                                    ->whereIn('tipo', $certificadosTiposGerais)
                                    ->wherePivot('valido', true)
                                    ->count();

        if ($certificadosEmitidosCount === 0) {
            return back()->withErrors(['cpf_evento' => 'Nenhum certificado de participação foi emitido para o seu CPF neste evento.'])->withInput();
        }

        // 6. Redireciona para a listagem
        return redirect()->route('certificado.disponiveis', [
            'user_id' => $user->id,
            'evento_id' => $request->evento_id,
            'cpf_validado' => hash('sha256', $user->id . $request->evento_id . 'cert-cpf-valid'),
        ])->with('success', 'Certificados disponíveis para download!');
    }

    public function validarCertificadoPorNome(Request $request)
    {
        $request->validate([
            'nome' => ['required', 'string', 'min:3', 'max:255'],
        ], [
            'nome.required' => 'O campo Nome é obrigatório.',
            'nome.min' => 'Digite pelo menos 3 caracteres para buscar.',
            'nome.max' => 'O nome deve ter no máximo 255 caracteres.',
        ]);

        $nomeBuscado = trim($request->nome);

        try {
            $usuarios = User::whereHas('certificados', function ($query) {
                $query->where('certificado_user.valido', true);
            })
            ->whereRaw('unaccent(lower(name)) ILIKE unaccent(lower(?))', ['%' . $nomeBuscado . '%'])
            ->with(['certificados' => function ($query) {
                $query->wherePivot('valido', true)
                      ->with('evento')
                      ->orderBy('certificado_user.created_at', 'desc');
            }])
            ->orderBy('name')
            ->paginate(30)
            ->appends(['nome' => $nomeBuscado]);
        } catch (\Exception $e) {
            \Log::warning('Erro ao usar unaccent na busca de certificados: ' . $e->getMessage());

            $usuarios = User::whereHas('certificados', function ($query) {
                $query->where('certificado_user.valido', true);
            })
            ->whereRaw('LOWER(name) ILIKE ?', ['%' . strtolower($nomeBuscado) . '%'])
            ->with(['certificados' => function ($query) {
                $query->wherePivot('valido', true)
                      ->with('evento')
                      ->orderBy('certificado_user.created_at', 'desc');
            }])
            ->orderBy('name')
            ->paginate(30)
            ->appends(['nome' => $nomeBuscado]);
        }

        if ($usuarios->isEmpty()) {
            return back()
                ->withInput()
                ->withErrors(['nome_busca' => 'Nenhum usuário com certificados foi encontrado com o nome informado.']);
        }

        $totalUsuarios = $usuarios->total();

        $tiposCertificados = Certificado::getTiposNomes();

        return view('certificados_por_nome', compact('usuarios', 'nomeBuscado', 'tiposCertificados', 'totalUsuarios'));
    }

    public function validarCertificadoForm()
    {
        $eventos = Evento::where('publicado', true)
            ->where('deletado', false)
            ->where('dataFim', '<', now())
            ->orderBy('nome', 'asc')
            ->get(['id', 'nome']);

        return view('validar', compact('eventos'));
    }

    public function certificadosDisponiveis(Request $request)
    {
        $token = $request->cpf_validado;
        $expectedToken = hash('sha256', $request->user_id . $request->evento_id . 'cert-cpf-valid');

        if ($token !== $expectedToken) {
            return redirect()->route('validarCertificado')->withErrors(['hash' => 'Sessão de validação expirada ou inválida. Tente novamente.']);
        }

        $user = User::findOrFail($request->user_id);
        $evento = Evento::findOrFail($request->evento_id);

        $certificadosTiposGerais = [TipoCertificado::Participante, TipoCertificado::Inscrito];

        $certificadosEmitidos = $user->certificados()
                                    ->whereHas('evento', fn($q) => $q->where('id', $evento->id))
                                    ->whereIn('tipo', $certificadosTiposGerais)
                                    ->wherePivot('valido', true)
                                    ->get();

        if ($certificadosEmitidos->isEmpty()) {
            return redirect()->route('validarCertificado')->withErrors(['hash' => 'Nenhum certificado disponível para download.']);
        }

        $listaCertificados = $certificadosEmitidos->map(function ($certificado) use ($user, $evento) {
            return [
                'nome' => $certificado->nome,
                'download_url' => route('verCertificado', [
                    'certificadoId' => $certificado->id,
                    'destinatarioId' => $user->id,
                    'trabalhoId' => 0
                ]),
            ];
        });

        return view('certificados_disponiveis', compact('user', 'evento', 'listaCertificados'));
    }

    private function gerar_pdf($certificado_user)
    {
        if ($certificado_user) {
            $certificado = Certificado::find($certificado_user->certificado_id);
            $evento = $certificado->evento;
            switch ($certificado->tipo) {
                case TipoCertificado::Apresentador:
                    return $this->gerar_pdf_certificado($certificado, $certificado_user->user_id, $certificado_user->trabalho_id, $evento);
                case TipoCertificado::Palestrante:
                    return $this->gerar_pdf_certificado($certificado, $certificado_user->user_id, $certificado_user->palestra_id, $evento);
                case TipoCertificado::OutrasComissoes:
                    return $this->gerar_pdf_certificado($certificado, $certificado_user->user_id, $certificado_user->comissao_id, $evento);
                default:
                    return $this->gerar_pdf_certificado($certificado, $certificado_user->user_id, 0, $evento);
            }
        } else {
            return redirect()->back()->withErrors(['hash' => 'Não existe certificado válido para esse código de verificação.']);
        }
    }

    public function verificar($hash)
    {
        $certificado_user = DB::table('certificado_user')->where([
            ['validacao', '=', urldecode($hash)],
            ['valido', '=', true],
        ])->first();
        return $this->gerar_pdf($certificado_user);
    }

    public function deletarEmissao(Request $request)
    {
        $request->validate(['certificado_user' => 'required']);
        $evento = Evento::find($request->evento);
        $this->authorize('isCoordenadorOrCoordenadorDaComissaoOrganizadora', $evento);
        DB::table('certificado_user')->where([
            ['id', '=', $request->certificado_user],
        ])->delete();

        return redirect()->back()->with('message', 'Emissão do certificado deletada com sucesso!');
    }
}
