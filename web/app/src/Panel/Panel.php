<?php

/**
 * GUI-Generic Builder
 * Panel.php — stałe panelu administracyjnego
 * @author Goral64
 */

namespace App\Panel;

final class Panel
{
    /**
     * Prefiks adresów panelu. Ta sama wartość jest w config/routes.yaml (sekcja panel)
     * oraz w config/packages/security.yaml (firewall i access_control).
     */
    public const PATH_PREFIX = '/set-panel';
}
