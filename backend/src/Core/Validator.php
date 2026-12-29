<?php
declare(strict_types=1);

namespace App\Core;

final class Validator
{
    /** @var array<string, string> */
    private array $errors = [];

    /**
     * @param array<string, mixed> $data
     * @param array<string, array<int, string>> $rules
     */
    public function validate(array $data, array $rules): bool
    {
        $this->errors = [];

        foreach ($rules as $field => $fieldRules) {
            $value = $data[$field] ?? null;
            $label = ucfirst(str_replace('_', ' ', $field));
            $isNullable = in_array('nullable', $fieldRules, true);
            $isEmpty = $value === null || $value === '' || (is_array($value) && count($value) === 0);

            if ($isEmpty) {
                if (in_array('required', $fieldRules, true)) {
                    $this->errors[$field] = "{$label} is required.";
                }
                if ($isNullable || !in_array('required', $fieldRules, true)) {
                    continue;
                }
            }

            foreach ($fieldRules as $rule) {
                if ($rule === 'required' || $rule === 'nullable') {
                    continue;
                }
                if ($rule === 'string' && !is_string($value)) {
                    $this->errors[$field] = "{$label} must be text.";
                    break;
                }
                if ($rule === 'email' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    $this->errors[$field] = "{$label} must be a valid email address.";
                    break;
                }
                if ($rule === 'numeric' && !is_numeric($value)) {
                    $this->errors[$field] = "{$label} must be a number.";
                    break;
                }
                if ($rule === 'integer' && filter_var($value, FILTER_VALIDATE_INT) === false) {
                    $this->errors[$field] = "{$label} must be a whole number.";
                    break;
                }
                if ($rule === 'date' && (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1)) {
                    $this->errors[$field] = "{$label} must use YYYY-MM-DD format.";
                    break;
                }
                if (str_starts_with($rule, 'min:')) {
                    $min = (float) substr($rule, 4);
                    if (is_numeric($value) && (float) $value < $min) {
                        $this->errors[$field] = "{$label} must be at least {$min}.";
                        break;
                    }
                    if (is_string($value) && !is_numeric($value) && mb_strlen(trim($value)) < (int) $min) {
                        $this->errors[$field] = "{$label} must be at least " . (int) $min . ' characters.';
                        break;
                    }
                }
                if (str_starts_with($rule, 'max:')) {
                    $max = (float) substr($rule, 4);
                    if (is_numeric($value) && (float) $value > $max) {
                        $this->errors[$field] = "{$label} must not exceed {$max}.";
                        break;
                    }
                    if (is_string($value) && mb_strlen(trim($value)) > (int) $max) {
                        $this->errors[$field] = "{$label} must not exceed " . (int) $max . ' characters.';
                        break;
                    }
                }
                if (str_starts_with($rule, 'in:')) {
                    $allowed = explode(',', substr($rule, 3));
                    if (!in_array((string) $value, $allowed, true)) {
                        $this->errors[$field] = "{$label} has an invalid selection.";
                        break;
                    }
                }
            }
        }

        return empty($this->errors);
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        return $this->errors;
    }

    public static function slugify(string $text): string
    {
        $slug = strtolower(trim($text));
        $slug = (string) preg_replace('/[^a-z0-9]+/', '-', $slug);
        $slug = trim($slug, '-');
        return $slug !== '' ? $slug : 'item-' . substr(bin2hex(random_bytes(3)), 0, 6);
    }
}
