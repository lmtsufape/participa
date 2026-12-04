<?php

namespace App\Http\Controllers\Submissao;

use App\Services\AcompanhamentoCertificados as Monitor;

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
use App\Jobs\EnviarEmailCertificadoJob;
use Illuminate\Support\Str;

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
        $tipos = Certificado::TIPO_ENUM;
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
        $tipos = [1 => 'Apresentadores', 'Membro da comissão científica', 'Membro da comissão organizadora', 'Revisores', 'Participantes', 'Palestrante', 'Coordenador da comissão científica', 'Membro de outra comissão', 'Inscrito em uma atividade', 'Inscrito no evento'];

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
            case Certificado::TIPO_ENUM['apresentador']:
                $validacao = DB::table('certificado_user')->where([
                    ['certificado_id', '=', $certificado->id],
                    ['user_id', '=', $destinatarioId],
                    ['trabalho_id', '=', $trabalhoId],
                ])->first()->validacao;
                break;
            case Certificado::TIPO_ENUM['expositor']:
                $validacao = DB::table('certificado_user')->where([
                    ['certificado_id', '=', $certificado->id],
                    ['user_id', '=', $destinatarioId],
                    ['palestra_id', '=', $trabalhoId],
                ])->first()->validacao;
                break;
            case Certificado::TIPO_ENUM['outras_comissoes']:
                $validacao = DB::table('certificado_user')->where([
                    ['certificado_id', '=', $certificado->id],
                    ['user_id', '=', $destinatarioId],
                    ['comissao_id', '=', $trabalhoId],
                ])->first()->validacao;
                break;
            case Certificado::TIPO_ENUM['inscrito_atividade']:
                $validacao = DB::table('certificado_user')->where([
                    ['certificado_id', '=', $certificado->id],
                    ['user_id', '=', $destinatarioId],
                    ['atividade_id', '=', $trabalhoId],
                ])->first()->validacao;
                break;
            default:
                break;
        }

        $qrcode = base64_encode(QrCode::color(106, 63, 89)->backgroundColor(255, 245, 227, 0)->generate($validacao));

        switch ($certificado->tipo) {
            case Certificado::TIPO_ENUM['apresentador']:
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
            case Certificado::TIPO_ENUM['comissao_cientifica']:
                $user = User::find($destinatarioId);
                $texto = $certificado->texto;
                $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', ['texto' => $texto, 'qrcode' => $qrcode, 'validacao' => $validacao, 'certificado' => $certificado, 'user' => $user, 'cargo' => 'Comissão Científica', 'evento' => $evento, 'dataHoje' => $certificado->data->isoFormat('LL'), 'now' => now()->isoFormat('LL')])->setPaper('a4', 'landscape');
                break;
            case Certificado::TIPO_ENUM['comissao_organizadora']:
                $user = User::find($destinatarioId);
                $texto = $certificado->texto;
                $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', ['texto' => $texto, 'qrcode' => $qrcode, 'validacao' => $validacao, 'certificado' => $certificado, 'user' => $user, 'cargo' => 'Comissão Organizadora', 'evento' => $evento, 'dataHoje' => $certificado->data->isoFormat('LL'), 'now' => now()->isoFormat('LL')])->setPaper('a4', 'landscape');
            case Certificado::TIPO_ENUM['revisor']:
                $user = User::find($destinatarioId);
                $texto = $certificado->texto;
                $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', ['texto' => $texto, 'qrcode' => $qrcode, 'validacao' => $validacao, 'certificado' => $certificado, 'user' => $user, 'cargo' => 'Revisor', 'evento' => $evento, 'dataHoje' => $certificado->data->isoFormat('LL'), 'now' => now()->isoFormat('LL')])->setPaper('a4', 'landscape');
                break;
            case Certificado::TIPO_ENUM['participante']:
                $user = User::find($destinatarioId);
                $texto = $certificado->texto;
                $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', ['texto' => $texto, 'qrcode' => $qrcode, 'validacao' => $validacao, 'certificado' => $certificado, 'user' => $user, 'cargo' => 'Participante', 'evento' => $evento, 'dataHoje' => $certificado->data->isoFormat('LL'), 'now' => now()->isoFormat('LL')])->setPaper('a4', 'landscape');
            case Certificado::TIPO_ENUM['inscrito']:
                $user = User::find($destinatarioId);
                $texto = $certificado->texto;
                $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', ['texto' => $texto, 'qrcode' => $qrcode, 'validacao' => $validacao, 'certificado' => $certificado, 'user' => $user, 'cargo' => 'Inscrito', 'evento' => $evento, 'dataHoje' => $certificado->data->isoFormat('LL'), 'now' => now()->isoFormat('LL')])->setPaper('a4', 'landscape');
                break;
            case Certificado::TIPO_ENUM['expositor']:
                $user = Palestrante::find($destinatarioId);
                $palestra = Palestra::find($trabalhoId);
                $texto = $certificado->texto;
                $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', ['texto' => $texto, 'qrcode' => $qrcode, 'validacao' => $validacao, 'certificado' => $certificado, 'user' => $user, 'palestra' => $palestra, 'cargo' => 'Expositor', 'evento' => $evento, 'dataHoje' => $certificado->data->isoFormat('LL'), 'now' => now()->isoFormat('LL')])->setPaper('a4', 'landscape');
                break;
            case Certificado::TIPO_ENUM['coordenador_comissao_cientifica']:
                $user = User::find($destinatarioId);
                $trabalho = Trabalho::find($trabalhoId);
                $texto = $certificado->texto;
                $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', ['texto' => $texto, 'qrcode' => $qrcode, 'validacao' => $validacao, 'certificado' => $certificado, 'user' => $user, 'trabalho' => $trabalho, 'cargo' => 'Coordenador comissão científica', 'evento' => $evento, 'dataHoje' => $certificado->data->isoFormat('LL'), 'now' => now()->isoFormat('LL')])->setPaper('a4', 'landscape');
                break;
            case Certificado::TIPO_ENUM['outras_comissoes']:
                $user = User::find($destinatarioId);
                $comissao = TipoComissao::find($trabalhoId);
                $texto = $certificado->texto;
                $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', ['texto' => $texto, 'qrcode' => $qrcode, 'validacao' => $validacao, 'certificado' => $certificado, 'user' => $user, 'comissao' => $comissao, 'cargo' => "membro da comissao {$comissao->nome}", 'evento' => $evento, 'dataHoje' => $certificado->data->isoFormat('LL'), 'now' => now()->isoFormat('LL')])->setPaper('a4', 'landscape');
                break;
            case Certificado::TIPO_ENUM['inscrito_atividade']:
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
        $destinatarios = [1 => 'Apresentadores', 'Membro da comissão científica', 'Membro da comissão organizadora', 'Revisores', 'Participantes', 'Palestrante', 'Coordenador da comissão científica', 'Membro de outra comissão', 'Inscrito em uma atividade', 'Inscrito no evento', Certificado::TIPO_ENUM['credenciado'] => 'Credenciados (Com presença confirmada)'];

        return view('coordenador.certificado.emissao', [
            'evento' => $evento,
            'certificados' => $certificados,
            'destinatarios' => $destinatarios,
        ]);
    }

    public function ajaxDestinatarios(Request $request)
    {
        if ($request->destinatario == Certificado::TIPO_ENUM['apresentador']) {
            $destinatarios = collect();
            $trab = Trabalho::select(['trabalhos.*', 'users.name as user_name'])->join('users', 'trabalhos.autorId', 'users.id')->where('eventoId', '=', $request->eventoId)->orderBy('user_name')->get();
            $trabalhos = collect();
            foreach ($trab as $trabalho) {
                $destinatarios->push($trabalho->autor);
                $trabalhos->push($trabalho);
                foreach ($trabalho->coautors as $coautor) {
                    $destinatarios->push($coautor->user);
                    $trabalhos->push($trabalho);
                }
            }
        } elseif ($request->destinatario == Certificado::TIPO_ENUM['comissao_cientifica'] || $request->destinatario == Certificado::TIPO_ENUM['coordenador_comissao_cientifica']) {
            $destinatarios = User::join('comissao_cientifica_eventos', 'users.id', '=', 'comissao_cientifica_eventos.user_id')->where('comissao_cientifica_eventos.evento_id', '=', $request->eventoId)->selectRaw('DISTINCT users.*')->get()->sortBy(
                function ($membro) {
                    return $membro->name;
                },
                SORT_REGULAR)->values()->all();
        } elseif ($request->destinatario == Certificado::TIPO_ENUM['comissao_organizadora']) {
            $destinatarios = User::join('comissao_organizadora_eventos', 'users.id', '=', 'comissao_organizadora_eventos.user_id')->where('comissao_organizadora_eventos.evento_id', '=', $request->eventoId)->selectRaw('DISTINCT users.*')->get()->sortBy(
                function ($membro) {
                    return $membro->name;
                },
                SORT_REGULAR)->values()->all();
        } elseif ($request->destinatario == Certificado::TIPO_ENUM['revisor']) {
            $destinatarios = User::join('revisors', 'users.id', '=', 'revisors.user_id')->where('revisors.evento_id', '=', $request->eventoId)->selectRaw('DISTINCT users.*')->get()->sortBy(
                function ($revisor) {
                    return $revisor->name;
                },
                SORT_REGULAR)->values()->all();
        } elseif ($request->destinatario == Certificado::TIPO_ENUM['participante']) {
            $autores = Trabalho::where('eventoId', $request->eventoId)->get()->pluck('autor');
            $cientifica = Evento::find($request->eventoId)->usuariosDaComissao;
            $organizadora = Evento::find($request->eventoId)->usuariosDaComissaoOrganizadora;
            $revisores = Revisor::where('evento_id', $request->eventoId)->get()->pluck('user');
            $coautores = Coautor::where('eventos_id', $request->eventoId)->get()->pluck('user');
            $inscritos = Inscricao::where('evento_id', $request->eventoId)->get()->pluck('user');
            $destinatarios = $autores->merge($cientifica)
                ->merge($organizadora)
                ->merge($revisores)
                ->merge($coautores)
                ->merge($inscritos)
                ->sortBy('name')->values()->unique('id')->all();
        } elseif ($request->destinatario == Certificado::TIPO_ENUM['inscrito']) {
            $destinatarios = Inscricao::where('evento_id', $request->eventoId)->get()->pluck('user');
        } elseif ($request->destinatario == Certificado::TIPO_ENUM['credenciado']) {
            $destinatarios = Inscricao::where('evento_id', $request->eventoId)
                                    ->where('finalizada', true)
                                    ->where('is_presente', true)
                                    ->get()
                                    ->pluck('user')
                                    ->sortBy('name')
                                    ->values();

        } elseif ($request->destinatario == Certificado::TIPO_ENUM['expositor']) {
            $destinatarios = Evento::find($request->eventoId)->palestrantes()->orderBy('nome')->get();
            $palestras = $destinatarios->map(function ($destinatario) {
                return $destinatario->palestra;
            });
        } elseif ($request->destinatario == Certificado::TIPO_ENUM['outras_comissoes']) {
            $comissao = TipoComissao::find($request->tipo_comissao_id);
            $destinatarios = $comissao->membros()->orderBy('name')->get();
        } elseif ($request->destinatario == Certificado::TIPO_ENUM['inscrito_atividade']) {
            $destinatarios = collect();
            if ($request->atividade == '0') {
                $ativ = Atividade::where('eventoId', $request->eventoId)->orderBy('titulo')->get();
            } else {
                $ativ = Atividade::where('id', $request->atividade)->get();
            }
            $atividades = collect();
            foreach ($ativ as $atividade) {
                foreach ($atividade->users()->orderBy('name')->get() as $destinatario) {
                    $destinatarios->push($destinatario);
                    $atividades->push($atividade);
                }
            }
        }
        switch ($request->destinatario) {
            case Certificado::TIPO_ENUM['apresentador']:
                $certificados = Certificado::where([['evento_id', $request->eventoId], ['tipo', Certificado::TIPO_ENUM['apresentador']]])->get();
                break;
            case Certificado::TIPO_ENUM['inscrito']:
                $certificados = Certificado::where([['evento_id', $request->eventoId], ['tipo', Certificado::TIPO_ENUM['inscrito']]])->get();
                break;
            case Certificado::TIPO_ENUM['comissao_cientifica']:
                $certificados = Certificado::where([['evento_id', $request->eventoId], ['tipo', Certificado::TIPO_ENUM['comissao_cientifica']]])->get();
                break;
            case Certificado::TIPO_ENUM['comissao_organizadora']:
                $certificados = Certificado::where([['evento_id', $request->eventoId], ['tipo', Certificado::TIPO_ENUM['comissao_organizadora']]])->get();
                break;
            case Certificado::TIPO_ENUM['revisor']:
                $certificados = Certificado::where([['evento_id', $request->eventoId], ['tipo', Certificado::TIPO_ENUM['revisor']]])->get();
                break;
            case Certificado::TIPO_ENUM['participante']:
                $certificados = Certificado::where([['evento_id', $request->eventoId], ['tipo', Certificado::TIPO_ENUM['participante']]])->get();
                break;
            case Certificado::TIPO_ENUM['expositor']:
                $certificados = Certificado::where([['evento_id', $request->eventoId], ['tipo', Certificado::TIPO_ENUM['expositor']]])->get();
                break;
            case Certificado::TIPO_ENUM['coordenador_comissao_cientifica']:
                $certificados = Certificado::where([['evento_id', $request->eventoId], ['tipo', Certificado::TIPO_ENUM['coordenador_comissao_cientifica']]])->get();
                break;
            case Certificado::TIPO_ENUM['outras_comissoes']:
                $certificados = Certificado::where([['evento_id', $request->eventoId], ['tipo', Certificado::TIPO_ENUM['outras_comissoes']], ['tipo_comissao_id', $request->tipo_comissao_id]])->get();
                break;
            case Certificado::TIPO_ENUM['inscrito_atividade']:
                if ($request->atividade == '0') {
                    $certificados = Certificado::where([['evento_id', $request->eventoId], ['tipo', Certificado::TIPO_ENUM['inscrito_atividade']]])->whereNull('atividade_id')->get();
                } else {
                    $certificados = Certificado::where([['evento_id', $request->eventoId], ['tipo', Certificado::TIPO_ENUM['inscrito_atividade']], ['atividade_id', $request->atividade]])->get();
                }
                break;
            case Certificado::TIPO_ENUM['credenciado']:
                $certificados = Certificado::where([['evento_id', $request->eventoId], ['tipo', Certificado::TIPO_ENUM['participante']]])->get(); // Certificados de Participante
                break;
            default:
                break;
        }
        if ($request->destinatario == Certificado::TIPO_ENUM['apresentador']) {
            $data = [
                'success' => true,
                'destinatarios' => $destinatarios,
                'trabalhos' => $trabalhos,
                'certificados' => $certificados,
            ];
        } elseif ($request->destinatario == Certificado::TIPO_ENUM['expositor']) {
            $data = [
                'success' => true,
                'destinatarios' => $destinatarios,
                'palestras' => $palestras,
                'certificados' => $certificados,
            ];
        } elseif ($request->destinatario == Certificado::TIPO_ENUM['outras_comissoes']) {
            $data = [
                'success' => true,
                'destinatarios' => $destinatarios,
                'comissao' => $comissao,
                'certificados' => $certificados,
            ];
        } elseif ($request->destinatario == Certificado::TIPO_ENUM['inscrito_atividade']) {
            $data = [
                'success' => true,
                'destinatarios' => $destinatarios,
                'atividades' => $atividades,
                'certificados' => $certificados,
            ];
        } else {
            $data = [
                'success' => true,
                'destinatarios' => $destinatarios,
                'certificados' => $certificados,
            ];
        }
        echo json_encode($data);
    }

    public function enviarCertificacao(Request $request)
    {
        $driver = config('queue.connections.'.config('queue.default').'.driver');
        if (! in_array($driver, ['database', 'redis', 'beanstalkd', 'sqs'], true)) {
            return back()->with('error', 'Configure uma fila assíncrona e seus workers antes de emitir certificados. O envio espaçado não funciona com a fila sync.');
        }
        if (in_array(config('cache.default'), ['array', 'null'], true)) {
            return back()->with('error', 'Configure um cache persistente para controlar o intervalo dos certificados.');
        }
        $request->validate(['certificado' => 'required', 'destinatario' => 'required|integer|between:1,11']);

        $evento = Evento::find($request->eventoId);
        $this->authorize('isCoordenadorOrCoordenadorDaComissaoOrganizadora', $evento);
        $certificado = Certificado::where('evento_id', $evento->id)->findOrFail($request->certificado);

        if ($certificado->medidas->count() == 0) {
            return redirect()->back()->with('error', 'Atualize o modelo do certificado antes de realizar emissões');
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
            $selecionados = $request->validate([
                'destinatarios' => ['required', 'array', 'min:1'],
                'destinatarios.*' => ['required', 'integer', 'min:1'],
            ])['destinatarios'];

            $destinatariosIds = Inscricao::where('evento_id', $evento->id)
                                        ->whereIn('user_id', $selecionados)
                                        ->where('finalizada', true)
                                        ->where('is_presente', true)
                                        ->distinct()
                                        ->pluck('user_id')
                                        ->toArray();

            $numDestinatarios = count($destinatariosIds);

            if ($numDestinatarios === 0) {
                return redirect()->back()->with('error', 'Nenhum dos selecionados possui inscrição confirmada e presença marcada neste evento.');
            }

            $registros = Monitor::iniciar($certificado->id, $destinatariosIds);
            foreach ($destinatariosIds as $i => $destinatario_id) {
                try {

                EmitirCertificadoPorDestinatarioJob::dispatch(
                    $destinatario_id,
                    'participante (credenciado)',
                    $certificado->id,
                    $evento->id,
                    $semAnexo,
                    null,
                    $registros[$i],
                );
                } catch (\Throwable $e) {
                    Monitor::falha($registros[$i], 'geracao');
                    report($e);
                }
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

            $registros = Monitor::iniciar($certificado->id, $destinatariosIds, (int) $destinatarioTipo === 6);
            switch ($destinatarioTipo) {
                case Certificado::TIPO_ENUM['apresentador']:
                    foreach ($destinatariosIds as $i => $destinarioId) {
                        try {
                        Monitor::atualizar($registros[$i], ['geracao' => 'gerando']);
                        $validacao = $validacoes[$i];
                        $url_validacao_direta = route('certificado.view', ['hash' => urlencode($validacao)], true);
                        $qrcode = base64_encode(QrCode::color(106, 63, 89)->backgroundColor(255, 245, 227, 0)->generate($url_validacao_direta));

                        $certificado->usuarios()->attach($destinarioId, ['validacao' => $validacao, 'trabalho_id' => $trabalhoIds[$i]]);

                        $user = User::find($destinarioId);
                        
                        if (empty($user) || empty($user->email)) {
                            throw new \RuntimeException('Destinatário sem e-mail.');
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
                            $this->agendarEmailCertificado($registros[$i], $user->email, new EmailCertificadoSemAnexo($user, 'apresentador de trabalho', $evento->nome, $link));
                        } else {
                            $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', ['texto' => $texto, 'qrcode' => $qrcode, 'validacao' => $validacao, 'certificado' => $certificado, 'user' => $user, 'trabalho' => $trabalho, 'coautores' => $coautores, 'cargo' => 'Apresentador', 'evento' => $evento, 'dataHoje' => $certificado->data->isoFormat('LL'), 'now' => now()->isoFormat('LL')])->setPaper('a4', 'landscape');
                            $this->agendarEmailCertificado($registros[$i], $user->email, new EmailCertificado($user, 'apresentador de trabalho', $evento->nome, $pdf));
                        }
                        } catch (\Throwable $e) {
                            Monitor::falha($registros[$i], 'geracao');
                            report($e);
                        }
                    }
                    break;
                case Certificado::TIPO_ENUM['comissao_cientifica']:
                case Certificado::TIPO_ENUM['comissao_organizadora']:
                case Certificado::TIPO_ENUM['revisor']:
                case Certificado::TIPO_ENUM['participante']:
                case Certificado::TIPO_ENUM['inscrito']:
                case Certificado::TIPO_ENUM['coordenador_comissao_cientifica']:
                    $cargoLabels = [
                        Certificado::TIPO_ENUM['comissao_cientifica'] => 'membro da Comissão Científica',
                        Certificado::TIPO_ENUM['comissao_organizadora'] => 'membro da Comissão Organizadora',
                        Certificado::TIPO_ENUM['revisor'] => 'avaliador/a',
                        Certificado::TIPO_ENUM['participante'] => 'participante',
                        Certificado::TIPO_ENUM['inscrito'] => 'inscrito',
                        Certificado::TIPO_ENUM['coordenador_comissao_cientifica'] => 'coordenador/a da comissão Científica',
                    ];
                    $cargo_label = $cargoLabels[$destinatarioTipo] ?? 'usuário';

                    foreach ($destinatariosIds as $i => $destinarioId) {
                        try {
                        Monitor::atualizar($registros[$i], ['geracao' => 'gerando']);
                        $validacao = $validacoes[$i];
                        $url_validacao_direta = route('certificado.view', ['hash' => urlencode($validacao)], true);
                        $qrcode = base64_encode(QrCode::color(106, 63, 89)->backgroundColor(255, 245, 227, 0)->generate($url_validacao_direta));
                        $certificado->usuarios()->attach($destinarioId, ['validacao' => $validacao]);
                        $user = User::find($destinarioId);
                        $texto = $certificado->texto;

                        if ($semAnexo) {
                            $link = route('certificado.view', urlencode($validacao));
                            $this->agendarEmailCertificado($registros[$i], $user->email, new EmailCertificadoSemAnexo($user, $cargo_label, $evento->nome, $link));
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
                            $this->agendarEmailCertificado($registros[$i], $user->email, new EmailCertificado($user, $cargo_label, $evento->nome, $pdf));
                        }
                        } catch (\Throwable $e) {
                            Monitor::falha($registros[$i], 'geracao');
                            report($e);
                        }
                    }
                    break;
                case Certificado::TIPO_ENUM['expositor']:
                    foreach ($destinatariosIds as $i => $destinarioId) {
                        try {
                        Monitor::atualizar($registros[$i], ['geracao' => 'gerando']);
                        $validacao = $validacoes[$i];
                        $url_validacao_direta = route('certificado.view', ['hash' => urlencode($validacao)], true);
                        $qrcode = base64_encode(QrCode::color(106, 63, 89)->backgroundColor(255, 245, 227, 0)->generate($url_validacao_direta));
                        $certificado->usuarios()->attach($destinarioId, ['validacao' => $validacao, 'palestra_id' => $palestraIds[$i]]);
                        $user = Palestrante::find($destinarioId);
                        $palestra = Palestra::find($palestraIds[$i]);
                        $texto = $certificado->texto;
                        if ($semAnexo) {
                            $link = route('certificado.view', urlencode($validacao));
                            $this->agendarEmailCertificado($registros[$i], $user->email, new EmailCertificadoSemAnexo($user, 'palestrante', $evento->nome, $link));
                        } else {
                            $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', ['texto' => $texto, 'qrcode' => $qrcode, 'validacao' => $validacao, 'certificado' => $certificado, 'user' => $user, 'palestra' => $palestra, 'cargo' => 'Expositor', 'evento' => $evento, 'dataHoje' => $certificado->data->isoFormat('LL'), 'now' => now()->isoFormat('LL')])->setPaper('a4', 'landscape');
                            $this->agendarEmailCertificado($registros[$i], $user->email, new EmailCertificado($user, 'palestrante', $evento->nome, $pdf));
                        }
                        } catch (\Throwable $e) {
                            Monitor::falha($registros[$i], 'geracao');
                            report($e);
                        }
                    }
                    break;
                case Certificado::TIPO_ENUM['outras_comissoes']:
                    foreach ($destinatariosIds as $i => $destinarioId) {
                        try {
                        Monitor::atualizar($registros[$i], ['geracao' => 'gerando']);
                        $validacao = $validacoes[$i];
                        $url_validacao_direta = route('certificado.view', ['hash' => urlencode($validacao)], true);
                        $qrcode = base64_encode(QrCode::color(106, 63, 89)->backgroundColor(255, 245, 227, 0)->generate($url_validacao_direta));
                        $certificado->usuarios()->attach($destinarioId, ['validacao' => $validacao, 'comissao_id' => $comissaoId]);
                        $user = User::find($destinarioId);
                        $comissao = TipoComissao::find($comissaoId);
                        $texto = $certificado->texto;
                        if ($semAnexo) {
                            $link = route('certificado.view', urlencode($validacao));
                            $this->agendarEmailCertificado($registros[$i], $user->email, new EmailCertificadoSemAnexo($user, "membro da comissão {$comissao->nome}", $evento->nome, $link));
                        } else {
                            $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', ['texto' => $texto, 'qrcode' => $qrcode, 'validacao' => $validacao, 'certificado' => $certificado, 'user' => $user, 'cargo' => "membro da comissão {$comissao->nome}", 'evento' => $evento, 'comissao' => $comissao, 'dataHoje' => $certificado->data->isoFormat('LL'), 'now' => now()->isoFormat('LL')])->setPaper('a4', 'landscape');
                            $this->agendarEmailCertificado($registros[$i], $user->email, new EmailCertificado($user, "membro da comissão {$comissao->nome}", $evento->nome, $pdf));
                        }
                        } catch (\Throwable $e) {
                            Monitor::falha($registros[$i], 'geracao');
                            report($e);
                        }
                    }
                    break;
                case Certificado::TIPO_ENUM['inscrito_atividade']:
                    foreach ($destinatariosIds as $i => $destinarioId) {
                        try {
                        Monitor::atualizar($registros[$i], ['geracao' => 'gerando']);
                        $validacao = $validacoes[$i];
                        $url_validacao_direta = route('certificado.view', ['hash' => urlencode($validacao)], true);
                        $qrcode = base64_encode(QrCode::color(106, 63, 89)->backgroundColor(255, 245, 227, 0)->generate($url_validacao_direta));
                        $certificado->usuarios()->attach($destinarioId, ['validacao' => $validacao, 'atividade_id' => $atividadeIds[$i]]);
                        $user = User::find($destinarioId);
                        $atividade = Atividade::find($atividadeIds[$i]);
                        $texto = $certificado->texto;
                        if ($semAnexo) {
                            $link = route('certificado.view', urlencode($validacao));
                            $this->agendarEmailCertificado($registros[$i], $user->email, new EmailCertificadoSemAnexo($user, "inscrito na atividade {$atividade->titulo}", $evento->nome, $link));
                        } else {
                            $pdf = Pdf::loadView('coordenador.certificado.certificado_preenchivel', ['texto' => $texto, 'qrcode' => $qrcode, 'validacao' => $validacao, 'certificado' => $certificado, 'user' => $user, 'cargo' => "inscrito na atividade {$atividade->titulo}", 'evento' => $evento, 'atividade' => $atividade, 'dataHoje' => $certificado->data->isoFormat('LL'), 'now' => now()->isoFormat('LL')])->setPaper('a4', 'landscape');
                            $this->agendarEmailCertificado($registros[$i], $user->email, new EmailCertificado($user, "inscrito na atividade {$atividade->titulo}", $evento->nome, $pdf));
                        }
                        } catch (\Throwable $e) {
                            Monitor::falha($registros[$i], 'geracao');
                            report($e);
                        }
                    }
                    break;
            }

            return redirect(route('coord.emitirCertificado', ['eventoId' => $evento->id]))->with(['success' => 'Solicitação processada. Consulte o acompanhamento do modelo para verificar os envios e eventuais falhas. Serão enviados até 10 por minuto, com intervalo entre as mensagens.']);
        }
    }

    private function agendarEmailCertificado($id, $email, $mensagem): void
    {
        if (empty($email)) throw new \RuntimeException('Destinatário sem e-mail.');
        $job = new EnviarEmailCertificadoJob($email, $mensagem, $id);
        Monitor::atualizar($id, ['geracao' => 'gerado', 'gerado_em' => now()]);
        dispatch($job);
    }

    public function listarEmissoes(Certificado $certificado)
    {
        $evento = $certificado->evento;
        $this->authorize('isCoordenadorOrCoordenadorDaComissaoOrganizadora', $evento);
        $usuarios = $certificado->usuarios;
        $comissao = null;
        $palestras = null;
        $trabalhos = null;
        $atividades = null;
        $tipos = Certificado::TIPO_ENUM;
        switch ($certificado->tipo) {
            case Certificado::TIPO_ENUM['apresentador']:
                $trabalhos = Trabalho::find($certificado->usuarios->pluck('pivot.trabalho_id'));
                break;
            case Certificado::TIPO_ENUM['inscrito_atividade']:
                $atividades = Atividade::find($certificado->usuarios->pluck('pivot.atividade_id'));
                break;
            case Certificado::TIPO_ENUM['expositor']:
                $palestras = Palestra::find($certificado->usuarios->pluck('pivot.palestra_id'));
                $usuarios = $certificado->usuariosPalestrantes;
                break;
            case Certificado::TIPO_ENUM['outras_comissoes']:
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
        // Carta de Aceite Validação
        if ($request->tipo == 'aceite') {
            $request->validate([
                'hash' => ['required', 'string', 'max:128'],
                'tipo' => ['required', 'in:certificado,aceite'],
            ]);

            $codigo = trim((string) $request->input('hash'));
            $norm = strtoupper(str_replace(['-', ' '], '', $codigo));

            if (!preg_match('/^[A-F0-9]{32,64}$/', $norm)) {
                return back()->withErrors(['hash' => 'Formato de código inválido.'])->withInput();
            }

            // 1. Tenta buscar caso seja o código do PDF (prefixo de 32 chars do hash ou hash completo de 64 chars)
            $trabalho = Trabalho::whereRaw('UPPER(hash_codigo_aprovacao) LIKE ?', [$norm . '%'])
                ->first();

            // 2. Se não encontrou, pode ser o código gerado no e-mail (onde o hash sha256 dele resulta no hash_codigo_aprovacao)
            if (!$trabalho) {
                $digest = hash('sha256', $norm);
                $trabalho = Trabalho::where('hash_codigo_aprovacao', $digest)->first();
            }

            if (!$trabalho || $trabalho->aprovado !== true) {
                return back()->withErrors(['hash' => 'Carta de aceite não encontrada para o código informado.'])->withInput();
            }

            return view('carta_de_aceite_sucesso_validacao', [
                'codigo' => $codigo,
                'trabalho' => $trabalho,
            ]);
        }
    
        // 2. Validações por CPF ou Nome
        if ($request->tipo == 'cpf_evento') {
            return $this->validarCertificadoPorCpf($request);
        }

        if ($request->tipo == 'nome') {
            return $this->validarCertificadoPorNome($request);
        }

        // 3. Validação de Certificado via Hash (seja via rota GET com parâmetro ou via POST)
        $hash = $request->input('hash') ?: $request->route('hash');

        if ($hash) {
            $hash_decodificado = urldecode($hash);

            // Busca direta por igualdade na tabela certificado_user
            $certificado_user = DB::table('certificado_user')->where([
                ['validacao', '=', $hash_decodificado],
                ['valido', '=', true],
            ])->first();

            // Fallback: caso o hash tenha sido gerado com Hash::make (bcrypt)
            if (!$certificado_user) {
                $certificado_users = DB::table('certificado_user')->where('valido', true)->get();
                $certificado_user = $certificado_users->filter(function ($item) use ($hash_decodificado) {
                    return Hash::check($hash_decodificado, $item->validacao);
                })->first();
            }

            if ($certificado_user) {
                return $this->gerar_pdf($certificado_user);
            }

            return redirect()->route('validarCertificado')
                ->withErrors(['hash' => 'Código de validação não encontrado ou inválido.'])
                ->withInput(['hash' => $hash]);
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
        $certificadosTiposGerais = [Certificado::TIPO_ENUM['participante'], Certificado::TIPO_ENUM['inscrito']];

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

        $certificadosTiposGerais = [Certificado::TIPO_ENUM['participante'], Certificado::TIPO_ENUM['inscrito']];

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
                case Certificado::TIPO_ENUM['apresentador']:
                    return $this->gerar_pdf_certificado($certificado, $certificado_user->user_id, $certificado_user->trabalho_id, $evento);
                case Certificado::TIPO_ENUM['expositor']:
                    return $this->gerar_pdf_certificado($certificado, $certificado_user->user_id, $certificado_user->palestra_id, $evento);
                case Certificado::TIPO_ENUM['outras_comissoes']:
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

    public function deletarEmissoesSelecionadas(Request $request, Certificado $certificado)
    {
        $this->authorize('isCoordenadorOrCoordenadorDaComissaoOrganizadora', $certificado->evento);
        $dados = $request->validate([
            'emissoes' => ['required', 'array', 'min:1'],
            'emissoes.*' => ['required', 'integer', 'min:1', 'distinct'],
        ]);
        $quantidade = DB::table('certificado_user')
            ->where('certificado_id', $certificado->id)
            ->whereIn('id', $dados['emissoes'])
            ->delete();

        return redirect()->route('coord.listarEmissoes', $certificado->id)
            ->with('message', "{$quantidade} emissão(ões) excluída(s). Os códigos correspondentes não são mais válidos.");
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

    public function downloadCartaAceitePdf($codigo)
    {
        $codigoLimpo = trim((string) $codigo);

        // 1. Se já for o hash SHA-256 de 64 caracteres (ou busca direta pelo hash no banco)
        $trabalho = Trabalho::with(['autor', 'coautors.user', 'modalidade'])
            ->where('hash_codigo_aprovacao', $codigoLimpo)
            ->first();

        // 2. Se não encontrou, pode ser o código com hífens (32 caracteres hexadecimais)
        if (!$trabalho) {
            $norm = strtoupper(str_replace(['-', ' '], '', $codigoLimpo));
            $digest = hash('sha256', $norm);
            $trabalho = Trabalho::with(['autor', 'coautors.user', 'modalidade'])
                ->where('hash_codigo_aprovacao', $digest)
                ->first();
        }

        // 3. Fallback: se for numérico (ID do trabalho) e o usuário tiver permissão
        if (!$trabalho && is_numeric($codigoLimpo)) {
            $trabalho = Trabalho::with(['autor', 'coautors.user', 'modalidade'])
                ->where('id', $codigoLimpo)
                ->where('aprovado', true)
                ->first();
        }

        if (!$trabalho || $trabalho->aprovado !== true) {
            abort(404, 'Carta de aceite não encontrada ou trabalho não aprovado.');
        }

        // Converte as imagens para base64 para o DomPDF renderizar sem erros
        $bannerBase64 = null;
        if (file_exists(public_path('img/banner-site-cbee.jpg'))) {
            $bannerBase64 = 'data:image/jpeg;base64,' . base64_encode(file_get_contents(public_path('img/banner-site-cbee.jpg')));
        }

        $assinaturaBase64 = null;
        if (file_exists(public_path('img/assinatura_presidente_cbee.png'))) {
            $assinaturaBase64 = 'data:image/png;base64,' . base64_encode(file_get_contents(public_path('img/assinatura_presidente_cbee.png')));
        }

        $logoBase64 = null;
        if (file_exists(public_path('img/logo-sbee.png'))) {
            $logoBase64 = 'data:image/png;base64,' . base64_encode(file_get_contents(public_path('img/logo-sbee.png')));
        }

        if (strlen($codigoLimpo) <= 36 && str_contains($codigoLimpo, '-')) {
            // Código original formatado (ex: E0D0-8623-5747-...)
            $codigoExibicao = strtoupper($codigoLimpo);
        } else {
            // Formata o hash SHA-256 do trabalho em blocos legíveis
            $hashOriginal = strtoupper($trabalho->hash_codigo_aprovacao);
            $codigoExibicao = chunk_split(substr($hashOriginal, 0, 32), 8, '-');
            $codigoExibicao = rtrim($codigoExibicao, '-');
        }

        $pdf = Pdf::loadView('pdf.carta_de_aceite_pdf', [
            'trabalho' => $trabalho,
            'codigo' => $codigoExibicao,
            'bannerBase64' => $bannerBase64,
            'assinaturaBase64' => $assinaturaBase64,
            'logoBase64' => $logoBase64,
        ])->setPaper('a4', 'portrait');

        $nomeArquivo = 'carta-de-aceite-' . \Illuminate\Support\Str::slug(substr($trabalho->titulo, 0, 40)) . '.pdf';

        return $pdf->download($nomeArquivo);
    }
}
