<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <style>
        @page { margin: 0; }

        .container {
            position: absolute;
            width: 1118px;
            height: 790px;
            border-style: solid;
            background-size: 100% 100%
        }

        #texto,#data {
            position: absolute;
        }

        #texto {
            text-align: justify;
        }

        .page_break { page-break-before: always; }

        @font-face {
            font-family: 'Friends';
            src: url('{{ public_path('fonts/friends/TTF/Friends-Normal.ttf') }}') format('truetype');
            font-weight: normal;
            font-style: normal;
        }

        @font-face {
            font-family: 'Friends';
            src: url('{{ public_path('fonts/friends/TTF/Friends-Black.ttf') }}') format('truetype');
            font-weight: bold;
            font-style: normal;
        }

        @font-face {
            font-family: 'Friends';
            src: url('{{ public_path('fonts/friends/TTF/Friends-Italic.ttf') }}') format('truetype');
            font-weight: normal;
            font-style: italic;
        }

        @font-face {
            font-family: 'Friends';
            src: url('{{ public_path('fonts/friends/TTF/Friends-BlackItalic.ttf') }}') format('truetype');
            font-weight: bold;
            font-style: italic;
        }

        @font-face {
            font-family: 'Friends';
            src: url('{{ public_path('fonts/friends/TTF/Friends-SemiBold.ttf') }}') format('truetype');
            font-weight: 600;
            font-style: normal;
        }

        @font-face {
            font-family: 'Friends';
            src: url('{{ public_path('fonts/friends/TTF/Friends-SemiBoldItalic.ttf') }}') format('truetype');
            font-weight: 600;
            font-style: italic;
        }

        @font-face {
            font-family: 'Friends';
            src: url('{{ public_path('fonts/friends/TTF/Friends-Thin.ttf') }}') format('truetype');
            font-weight: 100;
            font-style: normal;
        }

        @font-face {
            font-family: 'Friends';
            src: url('{{ public_path('fonts/friends/TTF/Friends-ThinItalic.ttf') }}') format('truetype');
            font-weight: 100;
            font-style: italic;
        }

        @font-face {
            font-family: 'Friends';
            src: url('{{ public_path('fonts/friends/TTF/Friends-UltraBold.ttf') }}') format('truetype');
            font-weight: 800;
            font-style: normal;
        }

        @font-face {
            font-family: 'Friends';
            src: url('{{ public_path('fonts/friends/TTF/Friends-UltraBoldItalic.ttf') }}') format('truetype');
            font-weight: 800;
            font-style: italic;
        }

        @font-face {
            font-family: 'Friends';
            src: url('{{ public_path('fonts/friends/TTF/Friends-UltraLight.ttf') }}') format('truetype');
            font-weight: 200;
            font-style: normal;
        }

        @font-face {
            font-family: 'Friends';
            src: url('{{ public_path('fonts/friends/TTF/Friends-UltraLightItalic.ttf') }}') format('truetype');
            font-weight: 200;
            font-style: italic;
        }

        @font-face {
            font-family: 'Friends';
            src: url('{{ public_path('fonts/friends/TTF/Friends-NormalItalic.ttf') }}') format('truetype');
            font-weight: normal;
            font-style: italic;
        }

        @font-face {
            font-family: 'Pally';
            src: url('{{ public_path('fonts/pally/WEB/fonts/Pally-Regular.woff2') }}') format('woff2'),
                 url('{{ public_path('fonts/pally/WEB/fonts/Pally-Regular.woff') }}') format('woff'),
                 url('{{ public_path('fonts/pally/WEB/fonts/Pally-Regular.ttf') }}') format('truetype');
            font-weight: 400;
            font-style: normal;
            font-display: swap;
        }

        @font-face {
            font-family: 'Pally';
            src: url('{{ public_path('fonts/pally/WEB/fonts/Pally-Medium.woff2') }}') format('woff2'),
                 url('{{ public_path('fonts/pally/WEB/fonts/Pally-Medium.woff') }}') format('woff'),
                 url('{{ public_path('fonts/pally/WEB/fonts/Pally-Medium.ttf') }}') format('truetype');
            font-weight: 500;
            font-style: normal;
            font-display: swap;
        }

        @font-face {
            font-family: 'Pally';
            src: url('{{ public_path('fonts/pally/WEB/fonts/Pally-Bold.woff2') }}') format('woff2'),
                 url('{{ public_path('fonts/pally/WEB/fonts/Pally-Bold.woff') }}') format('woff'),
                 url('{{ public_path('fonts/pally/WEB/fonts/Pally-Bold.ttf') }}') format('truetype');
            font-weight: 700;
            font-style: normal;
            font-display: swap;
        }

        @font-face {
            font-family: 'Pally-Variable';
            src: url('{{ public_path('fonts/pally/WEB/fonts/Pally-Variable.woff2') }}') format('woff2'),
                 url('{{ public_path('fonts/pally/WEB/fonts/Pally-Variable.woff') }}') format('woff'),
                 url('{{ public_path('fonts/pally/WEB/fonts/Pally-Variable.ttf') }}') format('truetype');
            font-weight: 400 700;
            font-style: normal;
            font-display: swap;
        }

    </style>
</head>
    @php
        if (isset($atividade)) {
            $texto = $atividade->preencherTagsCertificado($texto);
        }
        $fontf = null;
        if (preg_match('/font-family:\s*([^;"]+)/i', $texto, $matches)) {
            $fontf = trim($matches[1]);
        }
        $estiloData = \App\Support\EstiloTextoCertificado::extrair($texto,
            (float) $certificado->medidas->where('tipo', \App\Models\Submissao\Medida::TIPO_ENUM['texto'])->first()->fontSize);
    @endphp
    <body style="font-family: '{{$fontf}}'">
        @php
            $tipos = App\Models\Submissao\Medida::TIPO_ENUM;
        @endphp
        <div class="container" style="background-image: url({{ storage_path('/app/public/'.$certificado->caminho) }});">
            <div id="texto" style="
                left: {{$certificado->medidas->where("tipo", $tipos["texto"])->first()->x}}px;
                font-size: {{$certificado->medidas->where("tipo", $tipos["texto"])->first()->fontSize}}px;
                top:{{$certificado->medidas->where("tipo", $tipos["texto"])->first()->y}}px;
                width: {{$certificado->medidas->where("tipo", $tipos["texto"])->first()->largura}}px;">
                {!!
                    str_replace(
                        ['%AUTOR%', '%NOME_PESSOA%', '%TITULO_TRABALHO%', '%NOME_EVENTO%', '%TITULO_PALESTRA%', '%CPF%', '%NOME_COMISSAO%', '%COAUTORES%', '%NOME_ATIVIDADE%', '%CARGA_HORARIA%'],
                        [$trabalho->autor->name ?? "VARIAVEL INDEFINIDA", $user->name ?: $user->nome,$trabalho->titulo ?? "VARIAVEL INDEFINIDA", $evento->nome, $palestra->titulo ?? 'VARIAVEL INDEFINIDA', $user->cpf, $comissao->nome ?? 'VARIAVEL INDEFINIDA', $coautores ?? '', $atividade->titulo ?? 'VARIAVEL INDEFINIDA', $atividade->carga_horaria ?? 'VARIABLE INDEFINIDA'],
                        $texto
                    )
                !!}
            </div>
            <div id="data" style="
                left: {{$certificado->medidas->where("tipo", $tipos["data"])->first()->x}}px;
                font-size: {{ $estiloData['font-size'] }};
                font-family: {{ $estiloData['font-family'] }};
                color: {{ $estiloData['color'] }};
                top: {{$certificado->medidas->where("tipo", $tipos["data"])->first()->y}}px;
                width: {{$certificado->medidas->where("tipo", $tipos["data"])->first()->largura}}px;">
                {{ $certificado->local }}, {{ $dataHoje }}
            </div>
            @if(!$certificado->imagem_assinada)
                @foreach ($certificado->assinaturas as $assinatura)
                    @php
                        $medida = $certificado->medidas->where('tipo', $tipos["imagem_assinatura"])->where('assinatura_id', $assinatura->id)->first();
                    @endphp
                    <img id="data"
                         src="{{ storage_path('/app/public/'.$assinatura->caminho)}}"
                         style="
                    left: {{$medida->x}}px;
                    top: {{$medida->y}}px;
                    width: {{$medida->largura}}px;
                    padding-bottom: 5px;
                    @if($certificado->medidas->where('tipo', $tipos["linha_assinatura"])->where('assinatura_id', $assinatura->id)->first() == null)
                    border-bottom: 2px solid black;
                    @endif
                    "
                    >
                    @php
                        $medida = $certificado->medidas->where('tipo', $tipos["nome_assinatura"])->where('assinatura_id', $assinatura->id)->first();
                    @endphp
                    <div id="data" style="
                    left: {{$medida->x}}px;
                    font-size: {{$medida->fontSize}}px;
                    top: {{$medida->y}}px;
                    width: {{$medida->largura}}px;">
                        {{ $assinatura->nome }}
                    </div>
                    @php
                        $medida = $certificado->medidas->where('tipo', $tipos["linha_assinatura"])->where('assinatura_id', $assinatura->id)->first();
                    @endphp
                    @if($medida != null)
                        <div id="data" style="
                        left: {{$medida->x}}px;
                        top: {{$medida->y}}px;
                        width: {{$medida->largura}}px;
                        background-color: blue;
                        border-bottom: 2px solid black;">
                        </div>
                    @endif
                    @php
                        $medida = $certificado->medidas->where('tipo', $tipos["cargo_assinatura"])->where('assinatura_id', $assinatura->id)->first();
                    @endphp
                    <div id="data" style="
                    left: {{$medida->x}}px;
                    font-size: {{$medida->fontSize}}px;
                    top: {{$medida->y}}px;
                    width: {{$medida->largura}}px;">
                        {{ $assinatura->cargo }}
                    </div>
                @endforeach
            @endif
        @if ($certificado->verso)
            </div>

            <div class="page_break"></div>
            @if ($certificado->has_imagem_verso)
                <div class="container" style="background-image: url({{ storage_path('/app/public/'.$certificado->imagem_verso) }});">
            @else
                <div class="container" style="background-image: url({{ storage_path('/app/public/'.$certificado->caminho) }});">
            @endif
        @endif
            @php
                $medida = $certificado->medidas->where('tipo', $tipos["qrcode"])->first();
            @endphp
            <img style="
                position: absolute;
                left: {{$medida->x}}px;
                top: {{$medida->y}}px;
                width: {{$medida->largura}}px;"
                src="data:image/png;base64, {{ $qrcode }}">
            @php
                $medida = $certificado->medidas->where('tipo', $tipos["hash"])->first();
            @endphp
            <p style="
                position: absolute;
                left: {{$medida->x}}px;
                font-size: {{$medida->fontSize}}px;
                top: {{$medida->y}}px;
                width: {{$medida->largura}}px;
                color: #6A3F59;">
                <strong>Código para validação do certificado: </strong><br>
                {{$validacao}}
            </p>
            @php
                $medida = $certificado->medidas->where('tipo', $tipos["emissao"])->first();
            @endphp
            <p style="
                position: absolute;
                left: {{$medida->x}}px;
                font-size: {{$medida->fontSize}}px;
                top: {{$medida->y}}px;
                width: {{$medida->largura}}px;">
                <strong>Certificado emitido pela plataforma {{config('app.name')}}.</strong>
            </p>
            @php
                $medida = $certificado->medidas->where('tipo', $tipos["logo"])->first();
            @endphp
            <img style="
                position: absolute;
                left: {{$medida->x}}px;
                top: {{$medida->y}}px;
                width: {{$medida->largura}}px;"
                src="img/logo-icone.png">
        </div>
    </body>
</html>
