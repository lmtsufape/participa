<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class EmailCertificado extends Mailable
{
    use Queueable, SerializesModels;

    public $user;

    public $cargo;

    public $nomeEvento;

    public $pdf;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct($user, $cargo, string $nomeEvento, $pdf)
    {
        $this->user = $user;
        $this->cargo = $cargo;
        $this->nomeEvento = $nomeEvento;
        $this->pdf = $pdf;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        // O job lê os bytes do arquivo; a emissão direta fornece o objeto DomPDF.
        $conteudoPdf = is_string($this->pdf) ? $this->pdf : $this->pdf->output();

        return $this
            ->subject(config('app.name').' - Certificado')
            ->view('emails.emailEnviarCertificado')
            ->with([
                'user' => $this->user,
                'cargo' => $this->cargo,
                'evento' => $this->nomeEvento,
            ])
            ->attachData($conteudoPdf, 'Certificado.pdf', [
                'mime' => 'application/pdf',
            ]);
    }
}
