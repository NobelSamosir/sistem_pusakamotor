<?php

namespace App\Mail;

use App\Models\Setting;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Email berisi kode OTP 6 angka. */
class KodeOtpMail extends Mailable
{
    public const JUDUL = [
        'login' => 'Kode masuk',
        'reset' => 'Kode atur ulang kata sandi',
        'email' => 'Kode verifikasi email',
    ];

    public function __construct(public string $code, public string $purpose, public string $name, public int $minutes) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: self::JUDUL[$this->purpose].' '.Setting::showroom()['name'].': '.$this->code);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.kode-otp', with: [
            'judul' => self::JUDUL[$this->purpose],
            'showroom' => Setting::showroom()['name'],
        ]);
    }
}
