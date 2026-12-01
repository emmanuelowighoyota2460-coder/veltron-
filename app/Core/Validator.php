<?php
declare(strict_types=1);

namespace App\Core;

final class Validator
{
    /**
     * Validate input against a rule map.
     *
     * @param array<string,mixed> $data
     * @param array<string,string> $rules e.g. ['email' => 'required|email|max:190']
     * @return array<string,mixed> validated values (only keys present in rules)
     * @throws ValidationException
     */
    public static function validate(array $data, array $rules): array
    {
        $errors = [];
        $clean = [];

        foreach ($rules as $field => $ruleString) {
            $value = $data[$field] ?? null;
            $ruleList = explode('|', $ruleString);
            $isNullable = in_array('nullable', $ruleList, true) || in_array('sometimes', $ruleList, true);
            $isPresent = array_key_exists($field, $data) && $value !== null && $value !== '';

            if (in_array('sometimes', $ruleList, true) && !$isPresent) {
                continue;
            }

            if (!$isPresent) {
                if (in_array('required', $ruleList, true)) {
                    $errors[$field] = self::label($field) . ' is required.';
                } elseif ($isNullable) {
                    $clean[$field] = null;
                }
                continue;
            }

            $value = is_string($value) ? trim($value) : $value;
            $stringValue = is_scalar($value) ? (string) $value : '';

            foreach ($ruleList as $rule) {
                if (in_array($rule, ['required', 'nullable', 'sometimes'], true)) {
                    continue;
                }
                [$name, $parameter] = array_pad(explode(':', $rule, 2), 2, null);

                switch ($name) {
                    case 'email':
                        if (!filter_var($stringValue, FILTER_VALIDATE_EMAIL)) {
                            $errors[$field] ??= self::label($field) . ' must be a valid email address.';
                        }
                        break;
                    case 'url':
                        if (!filter_var($stringValue, FILTER_VALIDATE_URL)) {
                            $errors[$field] ??= self::label($field) . ' must be a valid URL.';
                        }
                        break;
                    case 'string':
                        if (!is_scalar($value)) {
                            $errors[$field] ??= self::label($field) . ' must be text.';
                        }
                        break;
                    case 'integer':
                        if (filter_var($stringValue, FILTER_VALIDATE_INT) === false) {
                            $errors[$field] ??= self::label($field) . ' must be a whole number.';
                        }
                        break;
                    case 'numeric':
                    case 'amount':
                        if (!is_numeric($stringValue)) {
                            $errors[$field] ??= self::label($field) . ' must be a number.';
                        } elseif ($name === 'amount' && ((float) $stringValue <= 0)) {
                            $errors[$field] ??= self::label($field) . ' must be greater than zero.';
                        }
                        break;
                    case 'min':
                        $min = (float) $parameter;
                        if (is_numeric($stringValue) && !preg_match('/[a-zA-Z]/', $stringValue)) {
                            if ((float) $stringValue < $min) {
                                $errors[$field] ??= self::label($field) . ' must be at least ' . $parameter . '.';
                            }
                        } elseif (mb_strlen($stringValue) < (int) $min) {
                            $errors[$field] ??= self::label($field) . ' must be at least ' . $min . ' characters.';
                        }
                        break;
                    case 'max':
                        $max = (float) $parameter;
                        if (is_numeric($stringValue) && !preg_match('/[a-zA-Z]/', $stringValue)) {
                            if ((float) $stringValue > $max) {
                                $errors[$field] ??= self::label($field) . ' may not be greater than ' . $parameter . '.';
                            }
                        } elseif (mb_strlen($stringValue) > (int) $max) {
                            $errors[$field] ??= self::label($field) . ' may not be longer than ' . (int) $max . ' characters.';
                        }
                        break;
                    case 'in':
                        $allowed = explode(',', (string) $parameter);
                        if (!in_array($stringValue, $allowed, true)) {
                            $errors[$field] ??= self::label($field) . ' is not a valid option.';
                        }
                        break;
                    case 'confirmed':
                        if (($data[$field . '_confirmation'] ?? null) !== $value) {
                            $errors[$field] ??= self::label($field) . ' confirmation does not match.';
                        }
                        break;
                    case 'date':
                        if (strtotime($stringValue) === false) {
                            $errors[$field] ??= self::label($field) . ' must be a valid date.';
                        }
                        break;
                    case 'after':
                        if (strtotime($stringValue) !== false && strtotime($stringValue) < strtotime('today')) {
                            $errors[$field] ??= self::label($field) . ' must be today or later.';
                        }
                        break;
                    case 'boolean':
                        if (!in_array($value, [true, false, 1, 0, '1', '0', 'on', 'off'], true)) {
                            $errors[$field] ??= self::label($field) . ' must be true or false.';
                        }
                        break;
                    case 'regex':
                        if (@preg_match((string) $parameter, $stringValue) !== 1) {
                            $errors[$field] ??= self::label($field) . ' has an invalid format.';
                        }
                        break;
                    case 'phone':
                        if (!preg_match('/^\+?[0-9][0-9\s\-()]{6,19}$/', $stringValue)) {
                            $errors[$field] ??= self::label($field) . ' must be a valid phone number.';
                        }
                        break;
                    case 'password':
                        if (strlen($stringValue) < 10
                            || !preg_match('/[A-Za-z]/', $stringValue)
                            || !preg_match('/[0-9]/', $stringValue)) {
                            $errors[$field] ??= 'Password must be at least 10 characters and include a letter and a number.';
                        }
                        break;
                }
            }

            if (!isset($errors[$field])) {
                $clean[$field] = is_string($value) ? trim($value) : $value;
            }
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        return $clean;
    }

    private static function label(string $field): string
    {
        return ucfirst(str_replace(['_', '.'], ' ', $field));
    }
}
