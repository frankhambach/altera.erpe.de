<?php

use App\Enums\PolityKind;
use App\Enums\SelfRule;

/** kind => [self-rule, allowed parents, federal, member] */
function polityKinds(): array
{
    return [
        'archidistrict' => [PolityKind::Archidistrict, SelfRule::Territory, [PolityKind::Federation, PolityKind::Confederation], false, true],
        'codependency' => [PolityKind::Codependency, SelfRule::Autonomy, [PolityKind::Federation], false, true],
        'confederation' => [PolityKind::Confederation, SelfRule::Sovereignty, [], true, false],
        'dependency' => [PolityKind::Dependency, SelfRule::Territory, [PolityKind::Independency, PolityKind::Federation, PolityKind::Confederation], false, false],
        'federation' => [PolityKind::Federation, SelfRule::Sovereignty, [], true, false],
        'independency' => [PolityKind::Independency, SelfRule::Sovereignty, [], false, false],
        'interdependency' => [PolityKind::Interdependency, SelfRule::Sovereignty, [PolityKind::Confederation], false, true],
        'mandate' => [PolityKind::Mandate, SelfRule::Territory, [], false, false],
    ];
}

test('every kind is listed', function () {
    expect(polityKinds())->toHaveCount(count(PolityKind::cases()));
});

test('the kind table', function (PolityKind $kind, SelfRule $selfRule, array $parents, bool $federal, bool $member) {
    expect($kind->selfRule())->toBe($selfRule)
        ->and($kind->allowedParentKinds())->toBe($parents)
        ->and($kind->hasParent())->toBe($parents !== [])
        ->and($kind->isFederal())->toBe($federal)
        ->and($kind->isAtomic())->toBe(! $federal, 'Only unions are not drawn.')
        ->and($kind->isMember())->toBe($member)
        ->and($kind->inheritsPlacement())->toBe($member, 'Only members take their placement from their parent.');
})->with(polityKinds());
