<?php

/**
 * GUI-Generic Builder
 * SettingValidator.php — normalizacja i walidacja wartości ustawień
 * @author Goral64
 */

namespace App\Settings;

use Cron\CronExpression;

use function array_map;
use function ctype_digit;
use function explode;
use function filter_var;
use function implode;
use function in_array;
use function preg_match;
use function str_starts_with;
use function strtolower;
use function trim;

use const FILTER_VALIDATE_EMAIL;
use const FILTER_VALIDATE_URL;

final class SettingValidator
{
    private const TRUE_VALUES = ['1', 'tak', 'true', 'on', 'yes'];
    private const FALSE_VALUES = ['0', 'nie', 'false', 'off', 'no', ''];

    // Adres w sieci lokalnej bez domeny najwyższego poziomu (np. ggb-test@localhost)
    private const LOCAL_EMAIL = '/^[A-Za-z0-9._%+-]+@[A-Za-z0-9-]+$/';

    /**
     * Zwraca wartość w postaci zapisywanej w bazie.
     *
     * @throws InvalidSettingValueException
     */
    public function normalize(SettingDefinition $definition, string $value): string
    {
        $value = trim($value);

        if ($definition->type === SettingType::Boolean) {
            $lower = strtolower($value);
            if (in_array($lower, self::TRUE_VALUES, true)) {
                return '1';
            }
            if (in_array($lower, self::FALSE_VALUES, true)) {
                return '0';
            }
            throw new InvalidSettingValueException($definition, 'oczekiwano tak/nie');
        }

        if ($definition->type === SettingType::EmailList && $value !== '') {
            $value = implode(',', array_map(trim(...), explode(',', $value)));
        }

        if ($value === '') {
            if ($definition->required) {
                throw new InvalidSettingValueException($definition, 'wartość jest wymagana');
            }

            return '';
        }

        $error = $this->typeError($definition, $value);
        if ($error === null && $definition->pattern !== null && preg_match($definition->pattern, $value) !== 1) {
            $error = 'nieprawidłowy format';
        }
        if ($error !== null) {
            throw new InvalidSettingValueException($definition, $error);
        }

        return $value;
    }

    private function isEmail(string $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_EMAIL) !== false || preg_match(self::LOCAL_EMAIL, $value) === 1;
    }

    private function typeError(SettingDefinition $definition, string $value): ?string
    {
        switch ($definition->type) {
            case SettingType::Url:
                return filter_var($value, FILTER_VALIDATE_URL) !== false && str_starts_with($value, 'https://')
                    ? null : 'oczekiwano adresu https://';
            case SettingType::Email:
                return $this->isEmail($value) ? null : 'nieprawidłowy adres e-mail';
            case SettingType::EmailList:
                foreach (explode(',', $value) as $email) {
                    if (!$this->isEmail($email)) {
                        return "nieprawidłowy adres e-mail: {$email}";
                    }
                }

                return null;
            case SettingType::Integer:
                if (!ctype_digit($value)) {
                    return 'oczekiwano liczby całkowitej';
                }
                $number = (int) $value;
                if ($definition->min !== null && $number < $definition->min) {
                    return "minimalna wartość to {$definition->min}";
                }
                if ($definition->max !== null && $number > $definition->max) {
                    return "maksymalna wartość to {$definition->max}";
                }

                return null;
            case SettingType::Cron:
                return preg_match('#^\S+(\s+\S+){4}$#', $value) === 1 && CronExpression::isValidExpression($value)
                    ? null : 'oczekiwano poprawnego wyrażenia cron z pięcioma polami';
            case SettingType::Branch:
                return preg_match('#^(?!-)[A-Za-z0-9._/-]+$#', $value) === 1 ? null : 'nieprawidłowa nazwa gałęzi';
            case SettingType::Dsn:
                return preg_match('#^[a-z0-9+.-]+://#', $value) === 1 ? null : 'oczekiwano DSN w postaci schemat://…';
            default:
                return null;
        }
    }
}
