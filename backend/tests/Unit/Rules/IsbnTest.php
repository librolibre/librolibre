<?php

namespace Tests\Unit\Rules;

use App\Rules\Isbn;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The ISBN validation rule on its own (#39): pure maths, no Laravel app, no database, no HTTP.
 * That is why it is a Unit test (PHPUnit's TestCase, not Tests\TestCase): it runs in milliseconds.
 *
 * ISBN-10: weights 10, 9, … 1; the sum must be divisible by 11. The last character can be X (= 10).
 * ISBN-13: weights 1, 3, 1, 3, …; the sum must be divisible by 10.
 */
class IsbnTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function validIsbns(): array
    {
        return [
            'ISBN-13' => ['9788420412146'],
            'ISBN-10' => ['8420412147'],
            'ISBN-10 ending in X' => ['080442957X'],
        ];
    }

    /** @return array<string, array{string}> */
    public static function invalidIsbns(): array
    {
        return [
            'ISBN-13, wrong check digit' => ['9788420412147'],
            'ISBN-10, wrong check digit' => ['8420412148'],
            'too short' => ['842041214'],
            '11 digits' => ['84204121470'],
            '12 digits' => ['978842041214'],
            'letters' => ['97884204121AB'],
            'X in an ISBN-13' => ['978842041214X'],
            'X not at the end' => ['08044295X7'],
            'empty' => [''],
        ];
    }

    /** @return list<string> */
    private function errorsRaised(string $isbn): array
    {
        $errors = [];
        (new Isbn)->validate('isbn', $isbn, function (string $message) use (&$errors) {
            $errors[] = $message;
        });

        return $errors;
    }

    /** A correct ISBN-10 or ISBN-13 passes the rule. */
    #[DataProvider('validIsbns')]
    public function test_valid_isbns_pass(string $isbn): void
    {
        $errors = $this->errorsRaised($isbn);
        $this->assertSame([], $errors);
    }

    /** Wrong length, wrong characters or a wrong check digit fails the rule. */
    #[DataProvider('invalidIsbns')]
    public function test_invalid_isbns_fail(string $isbn): void
    {
        $errors = $this->errorsRaised($isbn);
        $this->assertCount(1, $errors);
    }

    /** @return array<string, array{string, string}> */
    public static function isbnsToNormalize(): array
    {
        return [
            'already clean' => ['9788420412146', '9788420412146'],
            'hyphens' => ['978-84-204-1214-6', '9788420412146'],
            'spaces' => ['978 84 204 1214 6', '9788420412146'],
            'lowercase x' => ['0-8044-2957-x', '080442957X'],
            // Only hyphens and spaces: anything else is left for the rule to reject
            'dots are kept' => ['978.84.204.1214.6', '978.84.204.1214.6'],
        ];
    }

    /** normalize() removes hyphens and spaces and uppercases the x, nothing else. */
    #[DataProvider('isbnsToNormalize')]
    public function test_normalize(string $isbn, string $expected): void
    {
        $this->assertSame($expected, Isbn::normalize($isbn));
    }
}
