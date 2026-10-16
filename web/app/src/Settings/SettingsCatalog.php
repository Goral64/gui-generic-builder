<?php

/**
 * GUI-Generic Builder
 * SettingsCatalog.php — katalog wszystkich ustawień runtime zebrany z sekcji
 * @author Goral64
 */

namespace App\Settings;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

use function array_key_exists;
use function preg_replace;
use function strtolower;
use function usort;

final class SettingsCatalog
{
    /** @var array<string, SettingDefinition> */
    private array $definitions = [];

    /** @var array<string, string> grupa => etykieta */
    private array $groups = [];

    /**
     * @param iterable<SettingsSectionInterface> $sections
     */
    public function __construct(
        #[AutowireIterator(SettingsSectionInterface::TAG)]
        iterable $sections,
    ) {
        $sections = [...$sections];
        usort($sections, static fn(SettingsSectionInterface $a, SettingsSectionInterface $b): int => $a->getPosition() <=> $b->getPosition());
        foreach ($sections as $section) {
            $this->groups[$section->getGroup()] ??= $section->getLabel();
            foreach ($section->getDefinitions() as $definition) {
                if ($definition->group() !== $section->getGroup()) {
                    throw new \LogicException("Ustawienie {$definition->key} nie należy do grupy {$section->getGroup()}");
                }
                if (array_key_exists($definition->key, $this->definitions)) {
                    throw new \LogicException("Ustawienie {$definition->key} zdefiniowano więcej niż raz");
                }
                $this->definitions[$definition->key] = $definition;
            }
        }
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->definitions);
    }

    public function get(string $key): SettingDefinition
    {
        return $this->definitions[$key] ?? throw new UnknownSettingException($key);
    }

    /**
     * @return array<string, SettingDefinition>
     */
    public function all(): array
    {
        return $this->definitions;
    }

    /**
     * @return array<string, string> grupa => etykieta
     */
    public function groups(): array
    {
        return $this->groups;
    }

    /**
     * @return list<SettingDefinition>
     */
    public function inGroup(string $group): array
    {
        $result = [];
        foreach ($this->definitions as $definition) {
            if ($definition->group() === $group) {
                $result[] = $definition;
            }
        }

        return $result;
    }

    /**
     * Zamienia nazwę w stylu zmiennej środowiskowej (MAIL_DSN) na klucz (mail.dsn).
     * Nazwy grup nie zawierają podkreśleń, więc pierwsze podkreślenie oddziela grupę.
     */
    public function keyFromEnvName(string $name): string
    {
        $key = (string) preg_replace('/_/', '.', strtolower($name), 1);

        return $this->has($key) ? $key : throw new UnknownSettingException($name);
    }
}
