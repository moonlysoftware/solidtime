import { expect } from '@playwright/test';
import { PLAYWRIGHT_BASE_URL } from '../playwright/config';
import { test } from '../playwright/fixtures';
import {
    archiveProjectViaApi,
    createPlaceholderMemberViaImportApi,
    createProjectViaApi,
} from './utils/api';

// Each test registers a new user and creates test data via the API
test.describe.configure({ timeout: 45000 });

test('test that projects are split into an active and an archived tab', async ({ page, ctx }) => {
    await createProjectViaApi(ctx, { name: 'Current project' });
    await archiveProjectViaApi(ctx, await createProjectViaApi(ctx, { name: 'Old project' }));

    await page.goto(PLAYWRIGHT_BASE_URL + '/projects');
    const table = page.getByTestId('project_table');
    await expect(table.getByText('Current project')).toBeVisible();
    await expect(table.getByText('Old project')).toHaveCount(0);

    await page.getByRole('tab', { name: 'Archived' }).click();
    await expect(table.getByText('Old project')).toBeVisible();
    await expect(table.getByText('Current project')).toHaveCount(0);
});

test('test that members without an account are on the archived tab', async ({ page, ctx }) => {
    await page.goto(PLAYWRIGHT_BASE_URL + '/members');
    const table = page.getByTestId('member_table');
    await page.getByRole('tab', { name: 'Archived' }).click();
    await expect(table.getByText('No archived members')).toBeVisible();

    await createPlaceholderMemberViaImportApi(ctx, 'Former Colleague');
    await page.reload();
    await expect(table.getByText('John Doe')).toBeVisible();
    await expect(table.getByText('Former Colleague')).toHaveCount(0);

    await page.getByRole('tab', { name: 'Archived' }).click();
    await expect(table.getByText('Former Colleague')).toBeVisible();
    await expect(table.getByText('John Doe')).toHaveCount(0);
});
