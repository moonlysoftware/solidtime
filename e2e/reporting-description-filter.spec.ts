import { expect } from '@playwright/test';
import type { Page } from '@playwright/test';
import { test } from '../playwright/fixtures';
import { createTimeEntryViaApi } from './utils/api';
import {
    goToReporting,
    goToReportingDetailed,
    openReportingFilter,
    saveAsSharedReport,
} from './utils/reporting';

// Each test registers a new user and creates test data via the API
test.describe.configure({ timeout: 45000 });

const filter = (page: Page) => page.getByTestId('description_filter');
const searchField = (page: Page) => page.getByLabel('Search in descriptions');

test('test that the detailed report can be searched by description', async ({ page, ctx }) => {
    // More than one page, so that the search starts on another page than its results
    await Promise.all(
        Array.from({ length: 16 }, () =>
            createTimeEntryViaApi(ctx, { description: 'Development', duration: '10min' })
        )
    );
    await createTimeEntryViaApi(ctx, { description: 'Teammeeting', duration: '1h' });

    await goToReportingDetailed(page);
    await page.getByRole('button', { name: 'Next Page' }).click();
    await expect(page.getByRole('button', { name: 'Page 2' })).toHaveAttribute(
        'aria-current',
        'page'
    );

    // Part of a word, in another case
    await openReportingFilter(page, 'Description');
    await searchField(page).fill('MEETING');
    await expect(page.getByText('Teammeeting').first()).toBeVisible();
    await expect(page.getByText('Development')).toHaveCount(0);
    await expect(filter(page)).toContainText('Description: MEETING');

    // No results
    await searchField(page).fill('nothing has this');
    await expect(page.getByText('No time entries found')).toBeVisible();

    // Clearing the text shows all time entries again
    await page.getByRole('button', { name: 'Clear description search' }).click();
    await expect(page.getByText('Development').first()).toBeVisible();
    await expect(filter(page)).toHaveText('Description');
});

test('test that a shared report keeps the description search of the overview', async ({
    page,
    ctx,
}) => {
    await createTimeEntryViaApi(ctx, { description: 'Teammeeting', duration: '1h' });
    await createTimeEntryViaApi(ctx, { description: 'Development', duration: '2h' });

    await goToReporting(page);
    await expect(page.getByText('3:00:00').first()).toBeVisible();
    await openReportingFilter(page, 'Description');
    await searchField(page).fill('nothing has this');
    await expect(page.getByText('No time entries found').first()).toBeVisible();
    await searchField(page).fill('meeting');
    await page.keyboard.press('Enter');
    await expect(searchField(page)).toHaveCount(0);
    await expect(page.getByText('1:00:00').first()).toBeVisible();
    await expect(page.getByText('3:00:00')).toHaveCount(0);

    const { shareableLink } = await saveAsSharedReport(page, 'Meetings');
    await page.goto(shareableLink);
    await expect(page.getByText('1:00:00').first()).toBeVisible();
    await expect(page.getByText('3:00:00')).toHaveCount(0);
});
