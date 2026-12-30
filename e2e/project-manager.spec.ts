import { expect } from '@playwright/test';
import type { Page } from '@playwright/test';
import { PLAYWRIGHT_BASE_URL } from '../playwright/config';
import { test } from '../playwright/fixtures';
import { createPlaceholderMemberViaImportApi, createProjectViaApi } from './utils/api';

// Each test registers a new user and creates test data via the API
test.describe.configure({ timeout: 45000 });

async function chooseProjectManager(page: Page, name: string) {
    await page.getByRole('dialog').getByLabel('Project manager').click();
    await page.getByPlaceholder('Search for a project manager...').fill(name);
    await page.getByRole('option').filter({ hasText: name }).click();
}

test('test that projects can be assigned to and filtered by a project manager', async ({
    page,
    ctx,
}) => {
    await createPlaceholderMemberViaImportApi(ctx, 'Anna Example');
    await createProjectViaApi(ctx, { name: 'Unmanaged project' });
    await createProjectViaApi(ctx, { name: 'Project of Anna' });
    const table = page.getByTestId('project_table');

    await page.goto(PLAYWRIGHT_BASE_URL + '/projects');

    // Create a project with a project manager
    await page.getByRole('button', { name: 'Create Project' }).click();
    await page.getByLabel('Project name').fill('Project of John');
    await chooseProjectManager(page, 'John Doe');
    await page.getByRole('dialog').getByRole('button', { name: 'Create Project' }).click();
    await expect(table.getByText('John Doe')).toBeVisible();

    // Assign somebody without an account to an existing project
    await page.getByRole('button', { name: 'Actions for Project Project of Anna' }).click();
    await page.getByRole('menuitem').getByText('Edit').click();
    await chooseProjectManager(page, 'Anna');
    await page.getByRole('button', { name: 'Update Project' }).click();
    await expect(table.getByText('Anna Example')).toBeVisible();

    // Only names of members that manage a project
    await page.getByRole('button', { name: 'Filter projects' }).click();
    await page.getByRole('menuitem', { name: 'Project manager' }).click();
    await page.getByRole('menuitemcheckbox', { name: 'John Doe' }).click();
    await expect(table.getByText('Project of John')).toBeVisible();
    await expect(table.getByText('Project of Anna')).toHaveCount(0);
    await expect(table.getByText('Unmanaged project')).toHaveCount(0);

    // Several managers add up
    await page.getByRole('menuitemcheckbox', { name: 'Anna Example' }).click();
    await expect(table.getByText('Project of Anna')).toBeVisible();
    await expect(table.getByText('Project of John')).toBeVisible();
    await expect(table.getByText('Unmanaged project')).toHaveCount(0);
    await page.keyboard.press('Escape');
    await page.keyboard.press('Escape');

    await page.getByRole('button', { name: 'Remove Project manager filter' }).click();
    await expect(table.getByText('Unmanaged project')).toBeVisible();
});

test('test that employees do not see project managers', async ({ ctx, employee }) => {
    await createProjectViaApi(ctx, { name: 'Public project', is_public: true });
    await employee.page.goto(PLAYWRIGHT_BASE_URL + '/projects');
    const table = employee.page.getByTestId('project_table');
    await expect(table.getByText('Public project')).toBeVisible();
    await expect(table.getByText('Project Manager')).toHaveCount(0);
});
