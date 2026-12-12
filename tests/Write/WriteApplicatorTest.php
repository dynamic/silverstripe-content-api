<?php

namespace Dynamic\ContentApi\Tests\Write;

use Dynamic\ContentApi\Errors\ApiError;
use Dynamic\ContentApi\Errors\ErrorCode;
use Dynamic\ContentApi\Tests\Stub\ApiTestBlockPage;
use Dynamic\ContentApi\Tests\Stub\ApiTestCascadeObject;
use Dynamic\ContentApi\Tests\Stub\ApiTestElement;
use Dynamic\ContentApi\Tests\Stub\ApiTestMultiRelationalPolyCollidingDbFieldObject;
use Dynamic\ContentApi\Tests\Stub\ApiTestMultiRelationalPolyObject;
use Dynamic\ContentApi\Tests\Stub\ApiTestPolyObject;
use Dynamic\ContentApi\Write\WriteApplicator;
use SilverStripe\Core\Config\Config;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\ORM\DataObject;

class WriteApplicatorTest extends SapphireTest
{
    protected static $extra_dataobjects = [
        ApiTestPolyObject::class,
        ApiTestCascadeObject::class,
        ApiTestMultiRelationalPolyObject::class,
        ApiTestMultiRelationalPolyCollidingDbFieldObject::class,
    ];

    public function testTrustedChannelMaySetPolymorphicClassColumnDirectly(): void
    {
        // #25's "reject a direct {Name}Class payload key" rule exists to
        // stop untrusted request input from setting an arbitrary raw class
        // string with no ClassRegistry validation — it must not also block
        // the trusted $internalFields channel (the same one that already
        // writes ParentID/Sort), which by definition never carries
        // request-derived values.
        $applicator = WriteApplicator::create();
        $poly = ApiTestPolyObject::create(['Title' => 'Trusted Class write']);

        $applicator->applyFields($poly, ['Title' => 'Trusted Class write'], [
            'OwnerClass' => ApiTestCascadeObject::class,
        ]);

        $this->assertSame(ApiTestCascadeObject::class, $poly->OwnerClass);
    }

    /**
     * Regression for #34 code review: polymorphicRelationColumnRelation()
     * detects a multirelational has_one's synthetic {Name}Relation
     * companion column by string-stripping the 'Relation' suffix — it must
     * not false-positive when the stripped name coincidentally matches a
     * genuinely distinct, differently-typed has_one relation that happens
     * to literally be named "{Owner}Relation".
     */
    public function testRelationColumnDetectionDoesNotShadowAGenuinelyNamedDistinctRelation(): void
    {
        $applicator = WriteApplicator::create();

        // Shape of DataObject::hasOne() for a class declaring both a
        // multirelational polymorphic 'Owner' (normalized to DataObject::class
        // by the framework, per #34) AND an unrelated, real has_one literally
        // named 'OwnerRelation' pointing at a concrete class.
        $hasOne = [
            'Owner' => DataObject::class,
            'OwnerRelation' => ApiTestCascadeObject::class,
        ];

        // The genuine 'OwnerRelation' has_one always wins — the className
        // argument is irrelevant here since the collision guard must return
        // null before ever needing to check multirelational-ness.
        $this->assertNull(
            $applicator->polymorphicRelationColumnRelation('OwnerRelation', 'SomeClassNeverConsulted', $hasOne)
        );
    }

    /**
     * The companion-column detector must still correctly recognise the
     * synthetic {Name}Relation column when there's no colliding relation
     * name — using the real, schema-registered multirelational stub so
     * hasOneComponentHandlesMultipleRelations() is exercised for real.
     */
    public function testRelationColumnDetectionRecognisesTheSyntheticCompanionColumn(): void
    {
        $applicator = WriteApplicator::create();
        $hasOne = (array) ApiTestMultiRelationalPolyObject::create()->hasOne();

        $this->assertSame(
            'Owner',
            $applicator->polymorphicRelationColumnRelation(
                'OwnerRelation',
                ApiTestMultiRelationalPolyObject::class,
                $hasOne
            )
        );
    }

    /**
     * Regression for #34 code review (mirror of
     * testRelationColumnDetectionDoesNotShadowAGenuinelyNamedDistinctRelation
     * above, for the 'Class' suffix): the shared
     * polymorphicCompanionColumnRelation() helper's collision guard applies
     * to both companion-column detectors it backs. Before this PR's refactor
     * unified the two into one helper, polymorphicClassColumnRelation() had
     * no such guard at all — this pins the fix for that suffix too, not just
     * the new 'Relation' one.
     */
    public function testClassColumnDetectionDoesNotShadowAGenuinelyNamedDistinctRelation(): void
    {
        $applicator = WriteApplicator::create();

        $hasOne = [
            'Owner' => DataObject::class,
            'OwnerClass' => ApiTestCascadeObject::class,
        ];

        $this->assertNull(
            $applicator->polymorphicClassColumnRelation('OwnerClass', $hasOne)
        );
    }

    /**
     * The companion-column detector must still correctly recognise the
     * synthetic {Name}Class column when there's no colliding relation name —
     * the plain-string polymorphic form, unaffected by this PR's changes.
     */
    public function testClassColumnDetectionRecognisesTheSyntheticCompanionColumn(): void
    {
        $applicator = WriteApplicator::create();
        $hasOne = (array) ApiTestPolyObject::create()->hasOne();

        $this->assertSame('Owner', $applicator->polymorphicClassColumnRelation('OwnerClass', $hasOne));
    }

    /**
     * Regression for #34 code review: polymorphicRelationColumnRelation()
     * must not false-positive on a *non*-multirelational polymorphic
     * has_one — a bare {Name}Relation-suffixed column name must only match
     * when hasOneComponentHandlesMultipleRelations() actually confirms it,
     * not merely because the stripped relation name resolves to
     * DataObject::class.
     */
    public function testRelationColumnDetectionReturnsNullForAPlainPolymorphicHasOne(): void
    {
        $applicator = WriteApplicator::create();
        $hasOne = (array) ApiTestPolyObject::create()->hasOne();

        $this->assertNull(
            $applicator->polymorphicRelationColumnRelation('OwnerRelation', ApiTestPolyObject::class, $hasOne)
        );
    }

    /**
     * Regression for #34 code review: `polymorphicCompanionColumnRelation()`'s
     * docblock claims a plain `$db` field sharing a companion column's exact
     * name is a non-issue because `DataObjectSchema::databaseFields()`
     * merges has_one-derived composite columns *after* plain `$db` fields,
     * so the synthetic column always wins in the schema itself. This is a
     * claim about upstream framework merge order this repo doesn't control —
     * pin it with a real regression test so a future SilverStripe release
     * that changed that order would be caught here, not discovered as a
     * silent security regression in production.
     */
    public function testFrameworkCompositeColumnWinsOverAPlainDbFieldOfTheSameName(): void
    {
        $spec = DataObject::getSchema()->fieldSpec(
            ApiTestMultiRelationalPolyCollidingDbFieldObject::class,
            'OwnerRelation'
        );

        // ApiTestMultiRelationalPolyCollidingDbFieldObject declares a plain
        // 'OwnerRelation' => 'Varchar' $db field AND a multirelational
        // 'Owner' has_one (whose synthetic companion column is also named
        // 'OwnerRelation') — if the plain field ever won, this would report
        // something other than the composite's own 'Varchar' spec (they
        // happen to share a base type, so the real assertion is the
        // detector below, not this type string alone).
        $this->assertSame('Varchar', $spec);

        $applicator = WriteApplicator::create();
        $hasOne = (array) ApiTestMultiRelationalPolyCollidingDbFieldObject::create()->hasOne();

        // The detector must still recognise 'OwnerRelation' as Owner's
        // synthetic companion column — proving the framework's own merge
        // resolved the collision in favour of the composite field, exactly
        // as polymorphicCompanionColumnRelation()'s docblock claims.
        $this->assertSame(
            'Owner',
            $applicator->polymorphicRelationColumnRelation(
                'OwnerRelation',
                ApiTestMultiRelationalPolyCollidingDbFieldObject::class,
                $hasOne
            )
        );
    }

    /**
     * #64 review follow-up: an `ElementalArea`-type has_one FK (e.g. a
     * page's own "ElementalArea" relation) must never be directly
     * client-writable — the framework auto-provisions it
     * (`ElementalAreasExtension::onBeforeWrite()`), and a client repointing
     * it onto a different, already-populated area would relink that
     * area's whole existing element tree onto this record without any of
     * those elements passing `RecordWriter::
     * assertElementPlacementAllowed()`, which only ever inspects the
     * record actually being written. Asserted directly against
     * `isFieldWritable()` (not just via the `READONLY_FIELD` code an
     * ordinary allowlist rejection would also produce) so this doesn't
     * pass for the wrong reason if `ApiTestBlockPage` ever gains its own
     * `api_writable_fields`. Also unwritable when `$trusted` — no
     * in-process caller needs this either; `CompositionService::
     * resolveArea()` sets this FK via `setField()` directly, bypassing
     * `isFieldWritable()` entirely.
     */
    public function testElementalAreaTypedHasOneIsNeverDirectlyWritable(): void
    {
        if (!class_exists('DNADesign\\Elemental\\Models\\ElementalArea')) {
            $this->markTestSkipped('elemental not installed');
        }

        $applicator = WriteApplicator::create();

        $this->assertFalse($applicator->isFieldWritable(ApiTestBlockPage::class, 'ElementalAreaID', 'ElementalArea'));
        $this->assertFalse(
            $applicator->isFieldWritable(ApiTestBlockPage::class, 'ElementalAreaID', 'ElementalArea', true)
        );
    }

    /**
     * The bare FK-column key form (`ElementalAreaID` rather than the
     * relation name `ElementalArea`) must be rejected too, end to end
     * through `applyFields()` — it takes a different `$relationName`
     * derivation branch than the relation-name form the unit test above
     * exercises directly.
     */
    public function testElementalAreaFkColumnFormIsAlsoRejectedThroughApplyFields(): void
    {
        if (!class_exists('DNADesign\\Elemental\\Models\\ElementalArea')) {
            $this->markTestSkipped('elemental not installed');
        }

        $applicator = WriteApplicator::create();
        $page = ApiTestBlockPage::create(['Title' => 'FK column reparent attempt']);

        try {
            $applicator->applyFields($page, ['ElementalAreaID' => 999], []);
            $this->fail('Expected an ApiError for a direct ElementalAreaID FK write.');
        } catch (ApiError $error) {
            $this->assertSame(ErrorCode::READONLY_FIELD, $error->getErrorCode());
        }
    }

    /**
     * The guard above must not catch a `BaseElement`'s own "Parent"
     * has_one to its `ElementalArea` — that FK is exactly the placement
     * this module's #64 enforcement is built to check, not to block
     * outright. A SECOND `ElementalArea`-typed has_one on an element
     * subclass (e.g. a nested-area pattern) is deliberately NOT exempt —
     * only "Parent" is, matching the one relation
     * `assertElementPlacementAllowed()` actually inspects.
     */
    public function testABaseElementsOwnParentRelationIsExemptFromTheElementalAreaGuard(): void
    {
        if (!class_exists('DNADesign\\Elemental\\Models\\ElementalArea')) {
            $this->markTestSkipped('elemental not installed');
        }

        $applicator = WriteApplicator::create();

        $this->assertTrue($applicator->isFieldWritable(ApiTestElement::class, 'ParentID', 'Parent'));

        $area = \DNADesign\Elemental\Models\ElementalArea::create();
        $area->write();

        $element = ApiTestElement::create(['Title' => 'Attach attempt']);
        $applicator->applyFields($element, ['Parent' => (int) $area->ID], []);
        $this->assertSame((int) $area->ID, (int) $element->ParentID);
    }

    /**
     * #233: a class's `api_protected_fields` restricts client-supplied
     * fields only. A guarded-policy project typically lists an element's
     * `ParentID` there to keep it off the client surfaces, and the trusted channel
     * (a composition's server-derived `ParentID`) must still be able to
     * write it. The module's global `protected_fields` floor still applies
     * to trusted writes.
     */
    public function testTrustedChannelBypassesClassApiProtectedFieldsButNotTheGlobalFloor(): void
    {
        Config::modify()->set(ApiTestElement::class, 'api_protected_fields', ['ParentID', 'Parent']);
        $applicator = WriteApplicator::create();

        $this->assertFalse($applicator->isFieldWritable(ApiTestElement::class, 'ParentID', 'Parent'));
        $this->assertTrue($applicator->isFieldWritable(ApiTestElement::class, 'ParentID', 'Parent', true));
        $this->assertFalse($applicator->isFieldWritable(ApiTestElement::class, 'ClassName', null, true));

        $area = \DNADesign\Elemental\Models\ElementalArea::create();
        $area->write();

        $element = ApiTestElement::create(['Title' => 'Trusted attach']);
        $applicator->applyFields($element, ['Title' => 'Trusted attach'], ['ParentID' => (int) $area->ID]);
        $this->assertSame((int) $area->ID, (int) $element->ParentID);

        try {
            $applicator->applyFields(ApiTestElement::create(), ['ParentID' => 42], []);
            $this->fail('a client-supplied ParentID listed in api_protected_fields must be rejected');
        } catch (ApiError $error) {
            $this->assertSame(ErrorCode::READONLY_FIELD, $error->getErrorCode());
        }
    }

    /**
     * #286: a field-problem entry names the field and the code, but a
     * client that has to render a correction needs to know WHICH class the
     * entry was checked against — the same field name resolves differently
     * on different records. `class` is the record's ClassName, present on
     * both codes this issue names.
     */
    public function testFieldProblemDetailsCarryTheRecordClass(): void
    {
        $applicator = WriteApplicator::create();

        // UNKNOWN_FIELD: a payload key that is neither a db field nor a
        // relation on the record.
        try {
            $applicator->applyFields(ApiTestPolyObject::create(), ['NoSuchField' => 'x'], []);
            $this->fail('Expected an ApiError for an unknown field key.');
        } catch (ApiError $error) {
            $this->assertSame(ErrorCode::UNKNOWN_FIELD, $error->getErrorCode());
            $details = $error->getDetails();
            $this->assertSame('NoSuchField', $details[0]['field']);
            $this->assertSame(ApiTestPolyObject::class, $details[0]['class']);
        }

        // READONLY_FIELD: a polymorphic has_one's {Name}Class column, which
        // only the trusted channel may set (#25).
        try {
            $applicator->applyFields(
                ApiTestPolyObject::create(),
                ['OwnerClass' => ApiTestCascadeObject::class],
                []
            );
            $this->fail('Expected an ApiError for a direct polymorphic class-column write.');
        } catch (ApiError $error) {
            $this->assertSame(ErrorCode::READONLY_FIELD, $error->getErrorCode());
            $details = $error->getDetails();
            $this->assertSame('OwnerClass', $details[0]['field']);
            $this->assertSame(ApiTestPolyObject::class, $details[0]['class']);
        }
    }

    /**
     * The lenient half of the same contract: under `api_unknown_fields: lenient`
     * an unknown key is ignored with a warning instead of a 422, and that
     * warning reaches the client through `warnings` — so it has to carry
     * `class` too, exactly as the strict `details` entry does (#286).
     */
    public function testLenientUnknownFieldWarningAlsoCarriesTheRecordClass(): void
    {
        Config::modify()->set(ApiTestPolyObject::class, 'api_unknown_fields', 'lenient');
        $applicator = WriteApplicator::create();

        $applicator->applyFields(ApiTestPolyObject::create(), ['NoSuchField' => 'x'], []);

        $warnings = $applicator->getWarnings();
        $this->assertCount(1, $warnings);
        $this->assertSame(ErrorCode::UNKNOWN_FIELD->value, $warnings[0]['code']);
        $this->assertSame('NoSuchField', $warnings[0]['field']);
        $this->assertSame(ApiTestPolyObject::class, $warnings[0]['class']);
    }
}
