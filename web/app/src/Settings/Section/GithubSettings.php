<?php

/**
 * GUI-Generic Builder
 * GithubSettings.php — źródła GUI-Generic
 * @author Goral64
 */

namespace App\Settings\Section;

use App\Settings\SettingDefinition;
use App\Settings\SettingsSectionInterface;
use App\Settings\SettingType;

final class GithubSettings implements SettingsSectionInterface
{
    public function getGroup(): string
    {
        return 'github';
    }

    public function getPosition(): int
    {
        return 10;
    }

    public function getLabel(): string
    {
        return 'Źródła GUI-Generic';
    }

    public function getDefinitions(): array
    {
        return [
            // Repozytorium GUI-Generic
            // Nie są wymagane: bez nich strona główna jest niedostępna (formularz i nowe zamówienia), a kopia
            // repozytorium znika z dysku — App\Sources\SourceMode
            new SettingDefinition(
                'github.repository',
                'Repozytorium GUI-Generic',
                SettingType::Url,
                envVar: 'GITHUB_GG',
                help: 'Puste = strona główna i /test niedostępne (gotowe firmware nadal do pobrania).',
            ),
            new SettingDefinition(
                'github.branch',
                'Gałąź produkcyjna',
                SettingType::Branch,
                'master',
                envVar: 'GITHUB_GG_BRANCH',
                help: 'Puste = strona główna niedostępna (gotowe firmware nadal do pobrania).',
            ),
            new SettingDefinition(
                'github.branch_test',
                'Gałąź trybu /test',
                SettingType::Branch,
                envVar: 'GITHUB_GG_BRANCH_TEST',
                help: 'Puste = tryb testowy wyłączony.',
            ),
            new SettingDefinition(
                'github.token',
                'Token dostępu do repozytorium',
                secret: true,
                envVar: 'GITHUB_GG_TOKEN',
                help: 'Token GitHub dla repozytorium GUI-Generic (gałąź produkcyjna i testowa). Puste = repozytorium publiczne.',
            ),
            // Repozytorium forka
            new SettingDefinition(
                'github.fork_repository',
                'Repozytorium forka',
                SettingType::Url,
                envVar: 'GITHUB_GG_FORK',
                help: 'Puste = tryby /fork i /fork-test wyłączone.',
            ),
            new SettingDefinition(
                'github.fork_branch',
                'Gałąź forka',
                SettingType::Branch,
                'master',
                envVar: 'GITHUB_GG_FORK_BRANCH',
                help: 'Puste = tryb /fork wyłączony.',
            ),
            new SettingDefinition(
                'github.fork_branch_test',
                'Gałąź testowa forka',
                SettingType::Branch,
                envVar: 'GITHUB_GG_FORK_BRANCH_TEST',
                help: 'Puste = tryb /fork-test wyłączony.',
            ),
            new SettingDefinition(
                'github.fork_token',
                'Token dostępu do repozytorium forka',
                secret: true,
                envVar: 'GITHUB_GG_FORK_TOKEN',
                help: 'Token GitHub dla repozytorium forka (gałąź forka i testowa forka). Puste = repozytorium publiczne.',
            ),
            // Tożsamość git
            new SettingDefinition('github.user_name', 'Nazwa użytkownika git', envVar: 'GITHUB_USER', help: 'git config user.name'),
            new SettingDefinition('github.user_email', 'E-mail użytkownika git', SettingType::Email, envVar: 'GITHUB_USER_MAIL', help: 'git config user.email'),
        ];
    }
}
