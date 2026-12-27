<?php

namespace App\Support;

use Illuminate\Notifications\Messages\MailMessage;

/** E-Mail in den Farben einer Person: Der wichtigste Satz steht in ihrer Sprechblase. */
final class PersonalMail
{
    /**
     * @param  array{bubble: string, text: string, accent: string}  $colors  aus Present::palette()
     * @param  array<int, string>  $notes
     */
    public static function make(string $subject, array $colors, string $name, string $bubble, string $action, string $url, array $notes): MailMessage
    {
        return (new MailMessage)
            ->subject($subject)
            ->action($action, $url)
            ->view(['html' => 'mail.personal', 'text' => 'mail.personal-text'], [
                'subject' => $subject,
                'colors' => $colors,
                'name' => $name,
                'bubble' => $bubble,
                'notes' => $notes,
            ]);
    }
}
