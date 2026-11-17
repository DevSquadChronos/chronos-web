<?php

declare(strict_types = 1);

use App\Actions\Reports\SanitizeCsvCell;

test('a cell that could be read as a formula is neutralized', function (string $value): void {
    expect(new SanitizeCsvCell()->handle($value))->toBe("'" . $value);
})->with(['=SUM(A1)', '+1', '-1', '@cmd', "\tcell", "\rcell"]);

test('an ordinary cell is left unchanged', function (string $value): void {
    expect(new SanitizeCsvCell()->handle($value))->toBe($value);
})->with(['Ana Silva', '8h 00m', '', 'a=b']);
