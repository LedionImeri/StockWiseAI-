<?php
declare(strict_types=1);

/**
 * Small server-side validator.
 * Rules: required, email, max:N, min:N (strings), int, num, min_value:N, max_value:N, in:a,b,c, color, sku
 */
final class Validator
{
    private array $errors = [];
    private array $clean = [];

    public function __construct(private array $data)
    {
    }

    public static function make(array $data, array $rules): self
    {
        $v = new self($data);
        foreach ($rules as $field => $ruleString) {
            $v->apply($field, explode('|', $ruleString));
        }
        return $v;
    }

    private function apply(string $field, array $rules): void
    {
        $raw = $this->data[$field] ?? null;
        $value = is_string($raw) ? trim($raw) : $raw;
        $label = ucfirst(str_replace('_', ' ', $field));
        $required = in_array('required', $rules, true);

        if ($value === null || $value === '') {
            if ($required) {
                $this->errors[$field] = "$label is required.";
            }
            $this->clean[$field] = null;
            return;
        }

        foreach ($rules as $rule) {
            [$name, $arg] = array_pad(explode(':', $rule, 2), 2, null);
            $error = match ($name) {
                'email'     => filter_var($value, FILTER_VALIDATE_EMAIL) ? null : "$label must be a valid email address.",
                'max'       => mb_strlen((string) $value) <= (int) $arg ? null : "$label must be at most $arg characters.",
                'min'       => mb_strlen((string) $value) >= (int) $arg ? null : "$label must be at least $arg characters.",
                'int'       => filter_var($value, FILTER_VALIDATE_INT) !== false ? null : "$label must be a whole number.",
                'num'       => is_numeric($value) ? null : "$label must be a number.",
                'min_value' => is_numeric($value) && (float) $value >= (float) $arg ? null : "$label must be at least $arg.",
                'max_value' => is_numeric($value) && (float) $value <= (float) $arg ? null : "$label must be at most $arg.",
                'in'        => in_array((string) $value, explode(',', (string) $arg), true) ? null : "$label has an invalid value.",
                'color'     => preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $value) ? null : "$label must be a hex colour like #3366FF.",
                'sku'       => preg_match('/^[A-Za-z0-9][A-Za-z0-9\-_.]{1,39}$/', (string) $value) ? null : "$label may only contain letters, digits, - _ and . (2–40 chars).",
                default     => null,
            };
            if ($error !== null) {
                $this->errors[$field] = $error;
                break;
            }
        }
        if (in_array('int', $rules, true) && !isset($this->errors[$field])) {
            $value = (int) $value;
        } elseif (in_array('num', $rules, true) && !isset($this->errors[$field])) {
            $value = (float) $value;
        } elseif (in_array('email', $rules, true)) {
            $value = mb_strtolower((string) $value);
        }
        $this->clean[$field] = $value;
    }

    public function addError(string $field, string $message): void
    {
        $this->errors[$field] = $message;
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    public function errors(): array
    {
        return $this->errors;
    }

    public function firstError(): string
    {
        return (string) (array_values($this->errors)[0] ?? '');
    }

    public function data(): array
    {
        return $this->clean;
    }
}
