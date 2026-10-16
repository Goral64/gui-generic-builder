<?php

/**
 * GUI-Generic Builder
 * SourceTarget.php — jedno repozytorium źródeł GUI-Generic w katalogu danych
 * @author Goral64
 */

namespace App\Sources;

use function preg_replace;

final readonly class SourceTarget
{
    /**
     * @param string      $name       katalog w app_data/github (gg, gg-test, gg-fork, gg-fork-test)
     * @param string      $libLink    dowiązanie w app_data/code wskazujące na katalog lib repozytorium
     * @param string|null $repository adres repozytorium; null = źródło wyłączone (katalog zostanie usunięty)
     * @param string|null $token      token dostępu do prywatnego repozytorium
     * @param SourceMode|null $mode   tryb buildera, któremu służy repozytorium
     */
    public function __construct(
        public string $name,
        public string $libLink,
        public ?string $repository,
        public string $branch,
        public ?string $token = null,
        public ?SourceMode $mode = null,
    ) {}

    public function isEnabled(): bool
    {
        return $this->repository !== null && $this->repository !== '' && $this->branch !== '';
    }

    /**
     * Adres do klonowania — z tokenem w adresie (jak dotychczas w init.sh), bo z tego samego
     * adresu korzysta skrypt aktualizacji kodu uruchamiany przez automation (Config\Version).
     */
    public function cloneUrl(): string
    {
        $url = (string) $this->repository;
        if ($this->token === null || $this->token === '') {
            return $url;
        }

        return (string) preg_replace('#^https://#', 'https://' . $this->token . '@', $url);
    }
}
