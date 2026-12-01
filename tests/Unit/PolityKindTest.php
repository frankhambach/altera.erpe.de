<?php

namespace Tests\Unit;

use App\Enums\PolityKind;
use App\Enums\SelfRule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PolityKindTest extends TestCase
{
    /** kind => [self-rule, allowed parents, federal, member] */
    public static function kinds(): array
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

    public function test_every_kind_is_listed(): void
    {
        $this->assertCount(count(PolityKind::cases()), self::kinds());
    }

    #[DataProvider('kinds')]
    public function test_the_kind_table(PolityKind $kind, SelfRule $selfRule, array $parents, bool $federal, bool $member): void
    {
        $this->assertSame($selfRule, $kind->selfRule());
        $this->assertSame($parents, $kind->allowedParentKinds());
        $this->assertSame($parents !== [], $kind->hasParent());
        $this->assertSame($federal, $kind->isFederal());
        $this->assertSame(! $federal, $kind->isAtomic(), 'Only unions are not drawn.');
        $this->assertSame($member, $kind->isMember());
        $this->assertSame($member, $kind->inheritsPlacement(), 'Only members take their placement from their parent.');
    }
}
