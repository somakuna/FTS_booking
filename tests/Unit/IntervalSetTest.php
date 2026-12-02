<?php

use App\Services\Availability\IntervalSet;
use Carbon\CarbonImmutable;

it('starts empty', function () {
    expect(IntervalSet::empty()->isEmpty())->toBeTrue()
        ->and(IntervalSet::empty()->fits(0, 10))->toBeFalse();
});

it('adds and merges overlapping and touching intervals', function () {
    $set = IntervalSet::empty()
        ->add(10, 20)
        ->add(30, 40)
        ->add(20, 25)   // touches [10,20)
        ->add(35, 50)   // overlaps [30,40)
        ->add(0, 5);

    expect($set->toArray())->toBe([[0, 5], [10, 25], [30, 50]]);
});

it('bridges intervals when an added one spans a gap', function () {
    expect(IntervalSet::empty()->add(0, 10)->add(20, 30)->add(5, 25)->toArray())->toBe([[0, 30]]);
});

it('ignores empty and inverted intervals', function () {
    expect(IntervalSet::empty()->add(10, 10)->add(20, 10)->isEmpty())->toBeTrue();
});

it('is immutable', function () {
    $a = IntervalSet::empty()->add(0, 10);
    $a->add(20, 30);
    $a->subtract(0, 5);

    expect($a->toArray())->toBe([[0, 10]]);
});

it('subtracts from the middle, the edges and entirely', function () {
    $set = new IntervalSet([[0, 100]]);

    expect($set->subtract(40, 60)->toArray())->toBe([[0, 40], [60, 100]])
        ->and($set->subtract(0, 10)->toArray())->toBe([[10, 100]])
        ->and($set->subtract(90, 200)->toArray())->toBe([[0, 90]])
        ->and($set->subtract(-5, 500)->isEmpty())->toBeTrue()
        ->and($set->subtract(100, 120)->toArray())->toBe([[0, 100]]) // touching only
        ->and($set->subtract(50, 50)->toArray())->toBe([[0, 100]]);
});

it('subtracts across several intervals', function () {
    $set = new IntervalSet([[0, 10], [20, 30], [40, 50]]);

    expect($set->subtract(5, 45)->toArray())->toBe([[0, 5], [45, 50]])
        ->and($set->subtractSet(new IntervalSet([[0, 10], [25, 26]]))->toArray())->toBe([[20, 25], [26, 30], [40, 50]]);
});

it('intersects sets', function () {
    $a = new IntervalSet([[0, 10], [20, 30]]);
    $b = new IntervalSet([[5, 25], [28, 40]]);

    expect($a->intersect($b)->toArray())->toBe([[5, 10], [20, 25], [28, 30]])
        ->and($a->intersect(IntervalSet::empty())->isEmpty())->toBeTrue()
        ->and((new IntervalSet([[0, 10]]))->intersect(new IntervalSet([[10, 20]]))->isEmpty())->toBeTrue();
});

it('unions sets', function () {
    expect((new IntervalSet([[0, 10]]))->union(new IntervalSet([[10, 20], [30, 40]]))->toArray())->toBe([[0, 20], [30, 40]]);
});

it('checks whether an interval fits', function () {
    $set = new IntervalSet([[0, 10], [20, 30]]);

    expect($set->fits(0, 10))->toBeTrue()      // exact
        ->and($set->fits(2, 8))->toBeTrue()
        ->and($set->fits(5, 15))->toBeFalse()  // crosses the gap
        ->and($set->fits(10, 20))->toBeFalse() // the gap itself
        ->and($set->fits(25, 31))->toBeFalse()
        ->and($set->fits(5, 5))->toBeFalse();  // empty interval never fits
});

it('accepts dates and describes intervals in local time', function () {
    $start = CarbonImmutable::parse('2027-03-01 08:00', 'Europe/Zagreb');
    $set = IntervalSet::empty()->add($start, $start->addHours(4))->add($start->addHours(5), $start->addHours(16));

    expect($set->describe('Europe/Zagreb'))->toBe('08:00–12:00, 13:00–24:00')
        ->and(IntervalSet::empty()->describe('Europe/Zagreb'))->toBe('—');
});
