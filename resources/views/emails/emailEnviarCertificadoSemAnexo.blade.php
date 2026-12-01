@extends('emails.layouts.app')
@section('title', 'Certificado')

@section('content')

<div style="font-family: Arial, sans-serif; color: #374151; font-size: 15px; line-height: 1.7;">

    <h2 style="font-size: 22px; font-weight: 600; color: #1f2937; margin: 0 0 20px;">
        Olá, {{ $user->name }}!
    </h2>

    <p style="margin: 0 0 24px;">
        Agradecemos pela sua contribuição como
        <strong>{{ $cargo }}</strong> no evento
        <strong>{{ $nomeEvento }}</strong>.
    </p>

    <p style="margin: 0 0 24px; font-size: 15px; line-height: 1.7; color: #374151;">
        Seu certificado já está disponível. Você pode acessar,
        visualizar e baixar o documento através do botão abaixo.
    </p>


    <x-emails.button :href="$link">
        Acessar certificado
    </x-emails.button>


    <p style="margin: 0; font-size: 14px;">
        Agradecemos por fazer parte deste evento.
    </p>

</div>

@endsection

@section('footer')
    <p style="
        margin: 0 0 8px;
        font-size: 13px;
        color: #526675;
    ">
        Este é um e-mail automático da plataforma Participa.
    </p>

    <p style="
        margin: 0;
        font-size: 12px;
        color: #6b7d89;
    ">
        &copy; {{ now()->year }} {{ $nomeEvento }}
        • Não responda a este e-mail.
    </p>
@endsection
