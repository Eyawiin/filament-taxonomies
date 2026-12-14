import { expect, test } from '@playwright/test'
import AxeBuilder from '@axe-core/playwright'

const filterField = (page, label) =>
    page
        .locator('.fi-fo-field')
        .filter({ has: page.getByText(label, { exact: true }) })
        .locator('.taxonomy-term-field')
const item = (scope, name) => scope.getByRole('treeitem', { name, exact: true })
const trigger = (field) => field.locator('.taxonomy-term-trigger')
const popup = (field) => field.locator('.taxonomy-term-popup')
const search = (scope) => scope.getByRole('searchbox')
const indicators = (page) => page.locator('.fi-ta-filter-indicators')
const deck = (page, name) => page.locator('.fi-ta-row', { hasText: name })

let errors

test.beforeEach(({ page }) => {
    errors = []
    page.on('pageerror', (error) => errors.push(error.message))
})

test.afterEach(() => {
    expect(errors).toEqual([])
})

test('taxonomy filters narrow decks by a theme subtree and a searched catalog term', async ({
    page,
}) => {
    await page.goto('/admin/decks')
    await page.getByRole('button', { name: 'Filter', exact: true }).click()
    const themes = filterField(page, 'Themes')
    const catalog = filterField(page, 'Large catalog')
    await expect(themes).toHaveAttribute('data-layout', 'tree')
    await expect(catalog).toHaveAttribute('data-layout', 'dropdown')
    await expect(trigger(catalog)).toContainText('All')

    await item(themes, 'Disney').click()
    await expect(item(themes, 'Disney')).toHaveAttribute('aria-checked', 'true')
    // Filtering by a branch does not tick its children.
    await expect(item(themes, 'Lilo & Stitch')).toHaveAttribute(
        'aria-checked',
        'false',
    )
    await page.getByRole('button', { name: 'Apply filters' }).click()
    await expect(indicators(page)).toContainText('Themes: Disney')
    await expect(deck(page, 'Bicycle Lilo & Stitch')).toBeVisible()
    await expect(deck(page, 'Tally-Ho The Lion King')).toBeVisible()
    await expect(deck(page, 'Bee The Mandalorian')).toHaveCount(0)
    await expect(deck(page, 'Bicycle Wolves & Owls')).toHaveCount(0)

    // Filament closes its filter panel once the applied filters have rendered.
    await expect(trigger(catalog)).toBeHidden()
    await page.getByRole('button', { name: 'Filter', exact: true }).click()
    await trigger(catalog).click()
    await expect(popup(catalog)).toBeVisible()
    await expect(search(catalog)).toBeFocused()
    // 72 editions share this name; the path in the search picks one.
    await search(catalog).fill('lilo standard')
    await expect(popup(catalog).getByRole('treeitem')).toHaveCount(1)
    await expect(item(catalog, 'Standard edition')).toContainText(
        'Disney › Lilo & Stitch',
    )
    expect(
        (
            await new AxeBuilder({ page })
                .include('.taxonomy-term-field')
                .analyze()
        ).violations,
    ).toEqual([])
    await item(catalog, 'Standard edition').click()
    await expect(item(catalog, 'Standard edition')).toHaveAttribute(
        'aria-checked',
        'true',
    )
    // Escape closes only the term dropdown, not Filament's filter panel around it.
    await page.keyboard.press('Escape')
    await expect(popup(catalog)).toBeHidden()
    await expect(trigger(catalog)).toBeFocused()
    await expect(
        page.getByRole('button', { name: 'Apply filters' }),
    ).toBeVisible()
    // A second Escape, from the closed trigger, is Filament's again.
    await page.keyboard.press('Escape')
    await expect(trigger(catalog)).toBeHidden()
    await page.getByRole('button', { name: 'Filter', exact: true }).click()
    await page.getByRole('button', { name: 'Apply filters' }).click()

    await expect(indicators(page)).toContainText(
        'Large catalog: Lilo & Stitch › Standard edition',
    )
    await expect(deck(page, 'Playground: 90 selections')).toBeVisible()
    await expect(deck(page, 'Bicycle Lilo & Stitch')).toHaveCount(0)

    // The selection lives in the URL, so a reload keeps both filters.
    await page.reload()
    await expect(indicators(page)).toContainText('Themes: Disney')
    await expect(indicators(page)).toContainText(
        'Large catalog: Lilo & Stitch › Standard edition',
    )

    await indicators(page)
        .locator('.fi-badge', { hasText: 'Large catalog:' })
        .getByRole('button', { name: 'Remove filter' })
        .click()
    await expect(indicators(page)).not.toContainText('Large catalog')
    await expect(deck(page, 'Tally-Ho The Lion King')).toBeVisible()
})
