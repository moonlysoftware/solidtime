import { expect } from '@playwright/test';
import { test } from '../playwright/fixtures';
import { archiveProjectViaApi, createProjectViaApi } from './utils/api';
import {
    goToReporting,
    openReportingFilter,
    reportingFilter,
    waitForReportingUpdate,
} from './utils/reporting';

// Each test registers a new user and creates test data via the API
test.describe.configure({ timeout: 45000 });

test('test that the project filter hides archived projects', async ({ page, ctx }) => {
    await createProjectViaApi(ctx, { name: 'Active project' });
    await archiveProjectViaApi(ctx, await createProjectViaApi(ctx, { name: 'Old project' }));

    await goToReporting(page);
    const trigger = reportingFilter(page, 'Projects');
    const archived = page.getByRole('option').filter({ hasText: 'Old project' });
    await openReportingFilter(page, 'Projects');
    await expect(page.getByRole('option').filter({ hasText: 'Active project' })).toBeVisible();
    await expect(archived).toHaveCount(0);

    await page.getByRole('button', { name: 'Show archived projects (1)' }).click();
    await Promise.all([archived.click(), waitForReportingUpdate(page)]);
    await page.keyboard.press('Escape');
    await expect(trigger.getByText('1')).toBeVisible();

    // A selected project stays in the list, so that it can be deselected
    await trigger.click();
    await page.getByRole('button', { name: 'Hide archived projects' }).click();
    await expect(archived).toBeVisible();
    await archived.click();
    await expect(archived).toHaveCount(0);
});
