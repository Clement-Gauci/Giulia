<?php
namespace App\Access\Domain;

/**
 * Limitation des tentatives, indépendante de la session : supprimer son cookie
 * ne remet aucun compteur à zéro.
 */
interface LoginThrottle
{
    /**
     * Compte une tentative (demande de code ou saisie) sur l'ensemble du site,
     * toutes adresses et IP confondues. Consulté AVANT tout autre compteur :
     * au-delà du plafond, rien n'est écrit, ce qui borne la place prise par
     * les compteurs même face à une attaque venue de nombreuses IP.
     *
     * @return \DateTimeImmutable|null null si la tentative est acceptée, sinon l'heure de reprise
     */
    public function consumeGlobalAttempt(): ?\DateTimeImmutable;

    /**
     * Compte une demande de code depuis cette IP.
     *
     * @return \DateTimeImmutable|null null si la demande est acceptée, sinon l'heure de reprise
     */
    public function consumeCodeRequest(string $ip): ?\DateTimeImmutable;

    /**
     * Compte un envoi de code vers cette adresse, quelle que soit l'IP : on ne
     * doit pas pouvoir bombarder de mails une adresse autorisée.
     */
    public function allowCodeSend(EmailAddress $email): bool;

    /** @return \DateTimeImmutable|null l'heure de reprise si la connexion est bloquée */
    public function blockedUntil(EmailAddress $email, string $ip): ?\DateTimeImmutable;

    /** @return int essais restants avant blocage (0 : le blocage vient de commencer) */
    public function recordFailure(EmailAddress $email, string $ip): int;

    public function clearFailures(EmailAddress $email, string $ip): void;
}
