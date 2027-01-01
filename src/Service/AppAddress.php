<?php

namespace App\Service;

/**
 * Adresse de l'appli pour les boutons des mails, envoyés par les crons (sans requête HTTP) : la dernière utilisée par
 * l'utilisateur connecté (var/state/adresse.txt). Une adresse HTTPS (Tailscale, valable partout) n'est jamais remplacée
 * par une adresse HTTP (réseau de la maison seulement).
 */
final class AppAddress
{
    private readonly string $file;

    public function __construct(string $varDir)
    {
        $this->file = $varDir . '/state/adresse.txt';
    }

    public function remember(string $address): void
    {
        $address = rtrim($address, '/');
        $known = $this->base();
        if ($address === $known || ($known !== null && str_starts_with($known, 'https://') && !str_starts_with($address, 'https://'))) {
            return;
        }
        if (!is_dir(dirname($this->file))) {
            @mkdir(dirname($this->file), 0775, true);
        }
        @file_put_contents($this->file, $address, LOCK_EX);
    }

    /** Adresse complète d'une page, null si l'appli n'a pas encore été ouverte. */
    public function url(string $path = '/'): ?string
    {
        $base = $this->base();

        return $base === null ? null : $base . $path;
    }

    private function base(): ?string
    {
        $address = is_file($this->file) ? trim((string)@file_get_contents($this->file)) : '';

        return preg_match('~^https?://[^\s"<>]+$~', $address) === 1 ? $address : null;
    }
}
