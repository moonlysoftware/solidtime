import { expect } from '@playwright/test';
import type { Page } from '@playwright/test';
import { PLAYWRIGHT_BASE_URL } from '../playwright/config';
import { test } from '../playwright/fixtures';
import { createProjectViaApi, createTaskViaApi, createTimeEntryViaApi } from './utils/api';
import { goToReporting, openReportingFilter, reportingFilter } from './utils/reporting';

// Each test registers a new user and creates test data via the API
test.describe.configure({ timeout: 45000 });

const view = (page: Page) => page.getByTestId('reporting_view');

async function openTab(page: Page, name: 'Overview' | 'Detailed') {
    await view(page).getByRole('tab', { name }).click();
    await page.waitForURL(name === 'Detailed' ? '**/reporting/detailed' : '**/reporting');
}

async function selectOption(page: Page, filterName: 'Projects', option: string) {
    await openReportingFilter(page, filterName);
    await page.getByRole('option').filter({ hasText: option }).click();
    await page.keyboard.press('Escape');
}

test('test that the filters of the overview are kept in the detailed report and back', async ({
    page,
    ctx,
}) => {
    const project = await createProjectViaApi(ctx, { name: 'Website' });
    const other = await createProjectViaApi(ctx, { name: 'Webshop' });
    for (const [description, projectId] of [
        ['Website meeting', project.id],
        ['Website development', project.id],
        ['Webshop meeting', other.id],
    ]) {
        await createTimeEntryViaApi(ctx, { description, duration: '1h', projectId });
    }

    await goToReporting(page);
    await selectOption(page, 'Projects', 'Website');
    await openReportingFilter(page, 'Description');
    await page.getByLabel('Search in descriptions').fill('meeting');
    await page.keyboard.press('Enter');
    await expect(view(page).getByText('1:00:00').first()).toBeVisible();

    await openTab(page, 'Detailed');
    await expect(reportingFilter(page, 'Projects')).toContainText('1');
    await expect(reportingFilter(page, 'Description')).toContainText('Description: meeting');
    await expect(page.getByText('Website meeting').first()).toBeVisible();
    await expect(page.getByText('Website development')).toHaveCount(0);
    await expect(page.getByText('Webshop meeting')).toHaveCount(0);

    // A change in the detailed report also applies to the overview
    await selectOption(page, 'Projects', 'Webshop');
    await expect(page.getByText('Webshop meeting').first()).toBeVisible();
    await openTab(page, 'Overview');
    await expect(reportingFilter(page, 'Projects')).toContainText('2');
    await expect(view(page).getByText('2:00:00').first()).toBeVisible();
});

test('test that the project manager filter is kept in the detailed report', async ({
    page,
    ctx,
}) => {
    const managed = await createProjectViaApi(ctx, { name: 'Managed' });
    const other = await createProjectViaApi(ctx, { name: 'Unmanaged' });
    const response = await ctx.request.put(
        `${PLAYWRIGHT_BASE_URL}/api/v1/organizations/${ctx.orgId}/projects/${managed.id}`,
        { data: { ...managed, client_id: null, project_manager_id: ctx.memberId } }
    );
    expect(response.status()).toBe(200);
    for (const [description, projectId] of [
        ['Managed work', managed.id],
        ['Unmanaged work', other.id],
    ]) {
        await createTimeEntryViaApi(ctx, { description, duration: '1h', projectId });
    }

    await goToReporting(page);
    await openReportingFilter(page, 'Project managers');
    await page.getByRole('option', { name: 'John Doe' }).click();
    await page.keyboard.press('Escape');
    await expect(view(page).getByText('1:00:00').first()).toBeVisible();

    await openTab(page, 'Detailed');
    await expect(reportingFilter(page, 'Project managers')).toContainText('1');
    await expect(page.getByText('Managed work', { exact: true }).first()).toBeVisible();
    await expect(page.getByText('Unmanaged work', { exact: true })).toHaveCount(0);
});

test('test that opening a task keeps the filters, but not the task in the overview', async ({
    page,
    ctx,
}) => {
    const project = await createProjectViaApi(ctx, { name: 'Website' });
    const task = await createTaskViaApi(ctx, { name: 'Design', project_id: project.id });
    for (const description of ['Design meeting', 'Design work']) {
        await createTimeEntryViaApi(ctx, {
            description,
            duration: '1h',
            projectId: project.id,
            taskId: task.id,
        });
    }
    await page.addInitScript(() => {
        localStorage.setItem('reporting-group', 'task');
        localStorage.setItem('reporting-sub-group', 'project');
    });

    await goToReporting(page);
    await openReportingFilter(page, 'Description');
    await page.getByLabel('Search in descriptions').fill('meeting');
    await page.keyboard.press('Enter');
    await view(page).getByRole('link', { name: 'Design', exact: true }).click();
    await page.waitForURL(`**/reporting/detailed?task=${task.id}`);
    await expect(reportingFilter(page, 'Tasks')).toContainText('1');
    await expect(page.getByText('Design meeting').first()).toBeVisible();
    await expect(page.getByText('Design work')).toHaveCount(0);

    await openTab(page, 'Overview');
    await expect(reportingFilter(page, 'Description')).toContainText('Description: meeting');
    await expect(reportingFilter(page, 'Tasks')).toHaveCount(0);
});

test('test that a deleted project is removed from the kept filters', async ({ page, ctx }) => {
    const project = await createProjectViaApi(ctx, { name: 'Website' });
    await createTimeEntryViaApi(ctx, { description: 'Meeting', duration: '1h' });

    await goToReporting(page);
    await selectOption(page, 'Projects', 'Website');
    await expect(view(page).getByText('No time entries found').first()).toBeVisible();

    const response = await ctx.request.delete(
        `${PLAYWRIGHT_BASE_URL}/api/v1/organizations/${ctx.orgId}/projects/${project.id}`
    );
    expect(response.status()).toBe(204);
    await page.reload();

    await expect(view(page).getByText('1:00:00').first()).toBeVisible();
    await expect(reportingFilter(page, 'Projects')).toHaveText('Projects');
});

test('test that all filters can be cleared at once', async ({ page, ctx }) => {
    const project = await createProjectViaApi(ctx, { name: 'Website' });
    await createTimeEntryViaApi(ctx, {
        description: 'Website meeting',
        duration: '1h',
        projectId: project.id,
    });
    await createTimeEntryViaApi(ctx, { description: 'Development', duration: '2h' });
    const clearButton = view(page).getByRole('button', { name: 'Clear filters' });
    const range = page.getByTestId('date_range_picker_display');

    await goToReporting(page);
    await expect(view(page).getByText('3:00:00').first()).toBeVisible();
    await expect(clearButton).toHaveCount(0);

    await range.click();
    await page.getByRole('button', { name: 'This Week' }).click();
    await page.keyboard.press('Escape');
    await selectOption(page, 'Projects', 'Website');
    await openReportingFilter(page, 'Description');
    await page.getByLabel('Search in descriptions').fill('meeting');
    await page.keyboard.press('Enter');
    await expect(view(page).getByText('1:00:00').first()).toBeVisible();

    await clearButton.click();
    await expect(clearButton).toHaveCount(0);
    await expect(reportingFilter(page, 'Projects')).toHaveText('Projects');
    await expect(reportingFilter(page, 'Description')).toHaveCount(0);
    await expect(view(page).getByText('3:00:00').first()).toBeVisible();
    // The period stays
    await expect(range).toContainText('This Week');

    // Opening and closing the search does not bring the cleared text back
    await openReportingFilter(page, 'Description');
    await expect(page.getByLabel('Search in descriptions')).toHaveValue('');
    await page.keyboard.press('Enter');
    await expect(reportingFilter(page, 'Description')).toHaveText('Description');

    // The detailed report starts without the filters as well
    await openTab(page, 'Detailed');
    await expect(page.getByText('Development').first()).toBeVisible();
    await expect(page.getByText('Website meeting').first()).toBeVisible();
    await expect(clearButton).toHaveCount(0);
});

test('test that every filter can be added to the bar', async ({ page }) => {
    await goToReporting(page);
    // The most common filters are always in the bar
    await expect(page.locator('[data-filter]')).toHaveText(['Members', 'Projects', 'Clients']);

    // Adding a filter opens it, and removes it from the menu
    await openReportingFilter(page, 'Tasks');
    await expect(page.getByRole('option', { name: 'No Task' })).toBeVisible();
    await page.keyboard.press('Escape');
    await page.getByRole('button', { name: 'Add filter' }).click();
    await expect(page.getByRole('menuitem', { name: 'Tags' })).toBeVisible();
    await expect(page.getByRole('menuitem', { name: 'Tasks' })).toHaveCount(0);
    await page.keyboard.press('Escape');

    for (const [name, content] of [
        ['Teams', page.getByPlaceholder(/^Search for a Team/)],
        ['Projects', page.getByPlaceholder(/^Search for a Project/)],
        ['Project managers', page.getByPlaceholder(/^Search for a Project manager/)],
        ['Members', page.getByPlaceholder(/^Search for a Member/)],
        ['Clients', page.getByPlaceholder(/^Search for a Client/)],
        ['Tags', page.getByPlaceholder(/^Search for a Tag/)],
        ['Description', page.getByLabel('Search in descriptions')],
        ['Billable', page.getByRole('option', { name: 'Non Billable' })],
    ] as const) {
        await openReportingFilter(page, name);
        await expect(content).toBeVisible();
        await page.keyboard.press('Escape');
        await expect(content).toHaveCount(0);
    }
});
