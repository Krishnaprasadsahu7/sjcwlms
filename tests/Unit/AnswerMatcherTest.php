<?php

use App\Support\AnswerMatcher;

it('matches case-insensitively and ignores spacing and a trailing full stop or comma', function (string $given) {
    expect(AnswerMatcher::matches($given, ['Apple Pie']))->toBeTrue();
})->with(['apple pie', 'APPLE PIE', '  Apple   pie ', 'apple pie.', 'Apple Pie,']);

it('does not accept spelling mistakes, extra words or several trailing marks', function (string $given) {
    expect(AnswerMatcher::matches($given, ['apple pie']))->toBeFalse();
})->with(['aple pie', 'apple pies', 'apple pie..', 'an apple pie', '', '   ']);

it('handles Unicode text', function () {
    expect(AnswerMatcher::matches(' सेब ', ['सेब']))->toBeTrue()
        ->and(AnswerMatcher::matches('ÉCOLE', ['école']))->toBeTrue();
});

it('accepts any of several answers', function () {
    expect(AnswerMatcher::matches('kitten', ['cat', 'kitten']))->toBeTrue();
});

it('applies numeric tolerance only when set and both sides are numbers', function () {
    expect(AnswerMatcher::matches('3.140', ['3.14'], 0.01))->toBeTrue()
        ->and(AnswerMatcher::matches('3.2', ['3.14'], 0.05))->toBeFalse()
        ->and(AnswerMatcher::matches('3.15', ['3.14'], null))->toBeFalse()
        ->and(AnswerMatcher::matches('pi', ['3.14'], 0.01))->toBeFalse()
        ->and(AnswerMatcher::matches('three', ['three'], 0.5))->toBeTrue();
});

it('trims and collapses Unicode whitespace', function () {
    expect(AnswerMatcher::matches("\u{00A0}apple\u{00A0}", ['apple']))->toBeTrue()
        ->and(AnswerMatcher::matches("apple\u{3000}pie", ['apple pie']))->toBeTrue()
        ->and(AnswerMatcher::matches('apple .', ['apple']))->toBeTrue()
        ->and(AnswerMatcher::matches('apple ,', ['apple']))->toBeTrue()
        ->and(AnswerMatcher::matches('apple..', ['apple']))->toBeFalse();
});

it('normalizes directly', function () {
    expect(AnswerMatcher::normalize("\u{00A0} Apple \u{3000} Pie .\u{00A0}"))->toBe('apple pie')
        ->and(AnswerMatcher::normalize('A..'))->toBe('a.');
});
