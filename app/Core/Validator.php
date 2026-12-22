<?php
/**
 * Input Validator
 */

declare(strict_types=1);

class Validator
{
    private array $errors = [];
    private array $data = [];

    public function __construct(array $data)
    {
        $this->data = $data;
    }

    /** Validate required field */
    public function required(string $field, string $label = ''): self
    {
        $label = $label ?: ucfirst(str_replace('_', ' ', $field));
        if (!isset($this->data[$field]) || trim((string) $this->data[$field]) === '') {
            $this->errors[$field] = "$label is required.";
        }
        return $this;
    }

    /** Validate email format */
    public function email(string $field, string $label = ''): self
    {
        $label = $label ?: ucfirst(str_replace('_', ' ', $field));
        if (isset($this->data[$field]) && !filter_var($this->data[$field], FILTER_VALIDATE_EMAIL)) {
            $this->errors[$field] = "$label must be a valid email.";
        }
        return $this;
    }

    /** Validate numeric value */
    public function numeric(string $field, string $label = ''): self
    {
        $label = $label ?: ucfirst(str_replace('_', ' ', $field));
        if (isset($this->data[$field]) && !is_numeric($this->data[$field])) {
            $this->errors[$field] = "$label must be a number.";
        }
        return $this;
    }

    /** Validate minimum value */
    public function min(string $field, float $min, string $label = ''): self
    {
        $label = $label ?: ucfirst(str_replace('_', ' ', $field));
        if (isset($this->data[$field]) && (float) $this->data[$field] < $min) {
            $this->errors[$field] = "$label must be at least $min.";
        }
        return $this;
    }

    /** Validate maximum length */
    public function maxLength(string $field, int $max, string $label = ''): self
    {
        $label = $label ?: ucfirst(str_replace('_', ' ', $field));
        if (isset($this->data[$field]) && strlen((string) $this->data[$field]) > $max) {
            $this->errors[$field] = "$label must not exceed $max characters.";
        }
        return $this;
    }

    /** Validate mobile number (Indian) */
    public function mobile(string $field, string $label = 'Mobile'): self
    {
        if (isset($this->data[$field]) && !preg_match('/^[6-9]\d{9}$/', $this->data[$field])) {
            $this->errors[$field] = "$label must be a valid 10-digit number.";
        }
        return $this;
    }

    /** Validate date format */
    public function date(string $field, string $label = ''): self
    {
        $label = $label ?: ucfirst(str_replace('_', ' ', $field));
        if (isset($this->data[$field]) && !strtotime($this->data[$field])) {
            $this->errors[$field] = "$label must be a valid date.";
        }
        return $this;
    }

    /** Validate unique value in database */
    public function unique(string $field, string $table, string $column, ?int $exceptId = null, string $label = ''): self
    {
        $label = $label ?: ucfirst(str_replace('_', ' ', $field));
        if (!isset($this->data[$field])) {
            return $this;
        }

        $sql = "SELECT id FROM `$table` WHERE `$column` = ? AND deleted_at IS NULL";
        $params = [$this->data[$field]];

        if ($exceptId) {
            $sql .= ' AND id != ?';
            $params[] = $exceptId;
        }

        $exists = Database::fetchOne($sql, $params);
        if ($exists) {
            $this->errors[$field] = "$label already exists.";
        }
        return $this;
    }

    /** Check if validation passed */
    public function passes(): bool
    {
        return empty($this->errors);
    }

    /** Get validation errors */
    public function errors(): array
    {
        return $this->errors;
    }

    /** Get first error message */
    public function firstError(): ?string
    {
        return !empty($this->errors) ? reset($this->errors) : null;
    }
}
