<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Seu certificado está disponível</title>
</head>
<body style="margin:0;padding:0;background-color:#f3f5f6;font-family:Arial,Helvetica,sans-serif;color:#114048;">
    <div style="display:none;max-height:0;overflow:hidden;mso-hide:all;">Seu certificado {{ $comAnexo ? 'está em anexo' : 'está disponível para download' }}. Obrigado por fazer parte deste encontro!</div>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f3f5f6;">
        <tr><td align="center" style="padding:28px 12px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;background-color:#ffffff;border:1px solid #dce7ea;border-radius:8px;">
                <tr><td style="background-color:#3d93a9;border-radius:8px 8px 0 0;padding:10px 24px;color:#ffffff;font-size:12px;font-weight:bold;letter-spacing:2px;">CBEE · CERTIFICADOS</td></tr>
                <tr><td style="border-bottom:4px solid #f2a440;">
                    <img src="{{ $message->embed(public_path('img/banner-site-cbee.jpg')) }}" alt="Congresso Brasileiro de Etnobiologia e Etnoecologia" width="600" style="display:block;width:100%;max-width:600px;height:auto;border:0;">
                </td></tr>
                <tr><td style="padding:30px 24px 12px;">
                    <h1 style="margin:0 0 24px;color:#3d93a9;font-size:28px;line-height:1.25;">Seu certificado está disponível!</h1>
                    <p style="margin:0 0 18px;font-size:17px;line-height:1.6;">Olá, <strong>{{ $user->name }}</strong>!</p>
                    @php
                        $cargoExibido = match (mb_strtolower(trim($cargo))) {
                            'apresentador' => 'apresentador(a)',
                            'apresentador de trabalho' => 'apresentador(a) de trabalho',
                            default => $cargo,
                        };
                    @endphp
                    <p style="margin:0 0 24px;font-size:16px;line-height:1.7;">Com finalidade de maior comprovação do seu certificado de participação e apresentação de trabalhos no nosso XV CBEE, atualizamos os certificados inserindo a data de emissão do documento. Portanto, pedimos que considere o e-mail mais atual como documento oficial comprobatório.</p>
                    <p style="margin:0 0 24px;font-size:16px;line-height:1.7;">OBS.: o código de verificação do primeiro certificado enviado foi desativado por motivos de segurança. Certifique-se de baixar o anexo contido neste e-mail.</p>
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                        <tr><td style="padding:20px;background-color:#edf7f9;border-left:4px solid #f2a440;">
                            @if ($comAnexo)
                                <p style="margin:0 0 8px;font-size:17px;font-weight:bold;color:#114048;">Seu certificado está em anexo</p>
                                <p style="margin:0;font-size:15px;line-height:1.6;color:#114048;">Abra o arquivo <strong>Certificado.pdf</strong> anexado a este e-mail para visualizar e guardar o seu certificado.</p>
                            @else
                                <p style="margin:0 0 16px;font-size:15px;line-height:1.6;color:#114048;">Acesse o botão abaixo para visualizar e baixar o seu certificado.</p>
                                <table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr><td bgcolor="#3d93a9" style="border-radius:5px;">
                                    <a href="{{ $link }}" style="display:inline-block;padding:14px 22px;border:1px solid #3d93a9;border-radius:5px;color:#ffffff;font-size:16px;font-weight:bold;text-decoration:none;">Acessar certificado</a>
                                </td></tr></table>
                            @endif
                        </td></tr>
                    </table>
                    <p style="margin:24px 0;font-size:17px;line-height:1.6;color:#6A3F59;font-weight:bold;">Te esperamos em 2028 no XVI CBEE!</p>
                    <p style="margin:0 0 20px;font-size:15px;line-height:1.7;">Atenciosamente,<br>Comissão Organizadora do {{ $evento }}</p>
                </td></tr>
                <tr><td align="center" style="padding:18px 24px;background-color:#f2a440;border-radius:0 0 8px 8px;color:#6A3F59;font-size:13px;font-weight:bold;line-height:1.6;">{{ $evento }}</td></tr>
            </table>
        </td></tr>
    </table>
</body>
</html>
