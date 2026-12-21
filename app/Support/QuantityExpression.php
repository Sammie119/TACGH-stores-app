<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Evaluates a stock quantity entry without eval().
 *
 * Accepts a plain number ("25", "12.5") or a calculation that starts with "="
 * using + - * / and parentheses ("=20+15-5" → 30, "=(4*6)+3" → 27).
 * The same grammar is mirrored in the portal's JavaScript.
 */
class QuantityExpression
{
    private string $src;
    private int $pos = 0;

    public static function evaluate(string $input): float
    {
        $input = trim($input);
        if ($input === '') {
            throw new InvalidArgumentException('Enter a quantity.');
        }

        if ($input[0] === '=') {
            $expr = substr($input, 1);
        } elseif (preg_match('/^\d+(\.\d+)?$/', $input)) {
            return (float) $input;
        } else {
            throw new InvalidArgumentException('Enter a number, or a calculation starting with "=".');
        }

        $parser = new self();
        $parser->src = preg_replace('/\s+/', '', $expr);
        if ($parser->src === '') {
            throw new InvalidArgumentException('Enter a calculation after "=".');
        }

        $value = $parser->parseExpression();
        if ($parser->pos !== strlen($parser->src)) {
            throw new InvalidArgumentException('Invalid calculation.');
        }
        if (!is_finite($value)) {
            throw new InvalidArgumentException('Invalid calculation.');
        }

        return round($value, 2);
    }

    // expression := term (('+' | '-') term)*
    private function parseExpression(): float
    {
        $value = $this->parseTerm();
        while (($op = $this->peek()) === '+' || $op === '-') {
            $this->pos++;
            $rhs   = $this->parseTerm();
            $value = $op === '+' ? $value + $rhs : $value - $rhs;
        }
        return $value;
    }

    // term := factor (('*' | '/') factor)*
    private function parseTerm(): float
    {
        $value = $this->parseFactor();
        while (($op = $this->peek()) === '*' || $op === '/') {
            $this->pos++;
            $rhs = $this->parseFactor();
            if ($op === '/') {
                if ($rhs == 0.0) {
                    throw new InvalidArgumentException('Cannot divide by zero.');
                }
                $value /= $rhs;
            } else {
                $value *= $rhs;
            }
        }
        return $value;
    }

    // factor := '-' factor | '(' expression ')' | number
    private function parseFactor(): float
    {
        $c = $this->peek();
        if ($c === '-') {
            $this->pos++;
            return -$this->parseFactor();
        }
        if ($c === '(') {
            $this->pos++;
            $value = $this->parseExpression();
            if ($this->peek() !== ')') {
                throw new InvalidArgumentException('Missing closing bracket.');
            }
            $this->pos++;
            return $value;
        }
        if (preg_match('/\G\d+(\.\d+)?/', $this->src, $m, 0, $this->pos)) {
            $this->pos += strlen($m[0]);
            return (float) $m[0];
        }
        throw new InvalidArgumentException('Invalid calculation.');
    }

    private function peek(): ?string
    {
        return $this->src[$this->pos] ?? null;
    }
}
