<?php

namespace Tests\Feature\Fixes;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Setting\Entities\TaxIndustryGroup;
use Tests\TestCase;

/**
 * Regressions found while reviewing the U1–U6 UI commits.
 */
class UiReviewFixesTest extends TestCase
{
    use RefreshDatabase;

    private function makeGroup(string $code): TaxIndustryGroup
    {
        return TaxIndustryGroup::create([
            'code' => $code,
            'name' => 'Nhóm ' . $code,
            'vat_rate' => 1.00,
            'pit_rate' => 0.50,
            'is_default' => false,
            'is_active' => true,
        ]);
    }

    private function codeInputFor(string $html, int $groupId): string
    {
        $pattern = '/<input type="text" name="code" form="tax-group-update-' . $groupId . '"[^>]*>/';
        $this->assertSame(1, preg_match($pattern, $html, $match), 'row code input not found');

        return $match[0];
    }

    private function storeFormInput(string $html, string $field): string
    {
        $pattern = '/<input type="(?:text|number)" name="' . $field . '"(?! form=)[^>]*>/';
        $this->assertSame(1, preg_match($pattern, $html, $match), "store form {$field} input not found");

        return $match[0];
    }

    public function test_failed_tax_group_row_update_marks_only_that_row_and_keeps_typed_values(): void
    {
        $admin = $this->createAdminUser();
        $groupA = $this->makeGroup('GROUP_A');
        $groupB = $this->makeGroup('GROUP_B');

        $html = $this->actingAs($admin)
            ->from(route('settings.index'))
            ->followingRedirects()
            ->patch(route('settings.tax-groups.update', $groupB), [
                '_tax_group_form' => 'update-' . $groupB->id,
                'code' => 'GROUP_A', // duplicate -> validation error on "code"
                'name' => 'Tên mới chưa lưu',
                'vat_rate' => 2,
                'pit_rate' => 1,
            ])
            ->assertOk()
            ->getContent();

        $this->assertSame('GROUP_B', $groupB->fresh()->code);

        $rowB = $this->codeInputFor($html, $groupB->id);
        $this->assertStringContainsString('is-invalid', $rowB);
        $this->assertStringContainsString('value="GROUP_A"', $rowB, 'typed value must be kept for correction');

        $rowA = $this->codeInputFor($html, $groupA->id);
        $this->assertStringNotContainsString('is-invalid', $rowA);
        $this->assertStringContainsString('value="GROUP_A"', $rowA);

        $this->assertStringNotContainsString('is-invalid', $this->storeFormInput($html, 'code'));
        $this->assertStringContainsString('value="Tên mới chưa lưu"', $html);
    }

    public function test_failed_tax_group_create_marks_only_the_add_form_and_keeps_typed_values(): void
    {
        $admin = $this->createAdminUser();
        $group = $this->makeGroup('GROUP_A');

        $html = $this->actingAs($admin)
            ->from(route('settings.index'))
            ->followingRedirects()
            ->post(route('settings.tax-groups.store'), [
                '_tax_group_form' => 'store',
                'code' => 'NEW_GROUP',
                'name' => 'Nhóm mới',
                'vat_rate' => 150, // > 100 -> validation error
                'pit_rate' => 1,
            ])
            ->assertOk()
            ->getContent();

        $this->assertDatabaseMissing('tax_industry_groups', ['code' => 'NEW_GROUP']);

        $vat = $this->storeFormInput($html, 'vat_rate');
        $this->assertStringContainsString('is-invalid', $vat);
        $this->assertStringContainsString('value="150"', $vat);
        $this->assertStringContainsString('value="NEW_GROUP"', $this->storeFormInput($html, 'code'));

        $this->assertStringNotContainsString('is-invalid', $this->codeInputFor($html, $group->id));
    }

    public function test_successful_tax_group_update_ignores_the_form_marker_field(): void
    {
        $admin = $this->createAdminUser();
        $group = $this->makeGroup('GROUP_A');

        $this->actingAs($admin)
            ->patch(route('settings.tax-groups.update', $group), [
                '_tax_group_form' => 'update-' . $group->id,
                'code' => 'group_renamed',
                'name' => 'Đổi tên',
                'vat_rate' => 3,
                'pit_rate' => 1.5,
            ])
            ->assertRedirect(route('settings.index'));

        $fresh = $group->fresh();
        $this->assertSame('GROUP_RENAMED', $fresh->code);
        $this->assertSame('Đổi tên', $fresh->name);
    }
}
