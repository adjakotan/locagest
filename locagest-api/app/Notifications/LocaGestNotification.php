<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Base des notifications (L1, L3) : un message interne (canal « database », affiché tout de suite
 * dans la cloche) et un e-mail envoyé par la file d'attente « database » (worker : php artisan queue:work).
 */
abstract class LocaGestNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** Titre court (objet de l'e-mail, titre dans la cloche). */
    abstract protected function title(): string;

    /** Texte du message. */
    abstract protected function body(): string;

    /** Chemin du frontend où agir (ex. /owner/payments). */
    abstract protected function path(): string;

    protected function actionLabel(): string
    {
        return 'Ouvrir LocaGest';
    }

    /** Niveau d'importance pour l'affichage : info, warning, danger, success. */
    protected function level(): string
    {
        return 'info';
    }

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    /** Message interne immédiat ; e-mail via la file d'attente. */
    public function viaConnections(): array
    {
        return ['database' => 'sync'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title().' — LocaGest')
            ->greeting('Bonjour '.$notifiable->name.',')
            ->line($this->body())
            ->action($this->actionLabel(), rtrim(config('app.frontend_url'), '/').$this->path())
            ->salutation('L\'équipe LocaGest');
    }

    public function toArray(object $notifiable): array
    {
        return ['title' => $this->title(), 'body' => $this->body(), 'url' => $this->path(), 'level' => $this->level()];
    }

    protected static function money(int $amount): string
    {
        return number_format($amount, 0, ',', ' ').' FCFA';
    }
}
