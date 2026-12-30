import { expect } from '@playwright/test';
import { PLAYWRIGHT_BASE_URL } from '../playwright/config';
import { test, type TestContext } from '../playwright/fixtures';
import {
    createPlaceholderMemberViaImportApi,
    createProjectViaApi,
    createTimeEntryViaApi,
    getMembersViaApi,
} from './utils/api';
import {
    goToReporting,
    goToReportingDetailed,
    openReportingFilter,
    saveAsSharedReport,
    waitForDetailedReportingUpdate,
    waitForReportingUpdate,
} from './utils/reporting';

// Each test registers a new user and creates test data via the API
test.describe.configure({ timeout: 45000 });

async function createProjectWithTimeEntry(
    ctx: TestContext,
    data: { name: string; duration: string; projectManagerId: string | null }
) {
    const project = await createProjectViaApi(ctx, { name: 'Project ' + data.name });
    const response = await ctx.request.put(
        `${PLAYWRIGHT_BASE_URL}/api/v1/organizations/${ctx.orgId}/projects/${project.id}`,
        { data: { ...project, client_id: null, project_manager_id: data.projectManagerId } }
    );
    expect(response.status()).toBe(200);
    await createTimeEntryViaApi(ctx, {
        description: data.name,
        duration: data.duration,
        projectId: project.id,
    });
}

/**
 * One hour for the current user as project manager, two hours for Anna, four hours for nobody
 */
async function createProjectsWithTimeEntries(ctx: TestContext) {
    await createPlaceholderMemberViaImportApi(ctx, 'Anna Example');
    await createPlaceholderMemberViaImportApi(ctx, 'Manages Nothing');
    const anna = (await getMembersViaApi(ctx)).find((member) => member.name === 'Anna Example')!;
    const create = (name: string, duration: string, projectManagerId: string | null) =>
        createProjectWithTimeEntry(ctx, { name, duration, projectManagerId });
    await create('Work for John', '1h', ctx.memberId);
    await create('Work for Anna', '2h', anna.id);
    await create('Work for nobody', '4h', null);
}

test('test that the detailed report can be filtered by project managers', async ({ page, ctx }) => {
    await createProjectsWithTimeEntries(ctx);
    const work = (name: string) => page.getByText('Work for ' + name, { exact: true });
    const filter = page.getByTestId('project_manager_filter');

    await goToReportingDetailed(page);
    await expect(work('John').first()).toBeVisible();
    await expect(work('nobody').first()).toBeVisible();

    // Only names of members that manage a project
    await openReportingFilter(page, 'Project managers');
    await expect(page.getByRole('option')).toHaveText(['Anna Example', 'John Doe']);
    await Promise.all([
        waitForDetailedReportingUpdate(page),
        page.getByRole('option', { name: 'John Doe' }).click(),
    ]);
    await expect(work('John').first()).toBeVisible();
    await expect(work('Anna')).toHaveCount(0);
    await expect(work('nobody')).toHaveCount(0);

    // Several managers add up
    await page.getByRole('option', { name: 'Anna Example' }).click();
    await expect(work('Anna').first()).toBeVisible();
    await expect(work('John').first()).toBeVisible();
    await expect(work('nobody')).toHaveCount(0);
    await expect(filter).toContainText('2');
});

test('test that a shared report keeps the project manager filter of the overview', async ({
    page,
    ctx,
}) => {
    await createProjectsWithTimeEntries(ctx);

    await goToReporting(page);
    await expect(page.getByText('7:00:00').first()).toBeVisible();
    await openReportingFilter(page, 'Project managers');
    await Promise.all([
        waitForReportingUpdate(page),
        page.getByRole('option', { name: 'John Doe' }).click(),
    ]);
    await page.keyboard.press('Escape');
    await expect(page.getByText('7:00:00')).toHaveCount(0);
    await expect(page.getByText('1:00:00').first()).toBeVisible();

    const { shareableLink } = await saveAsSharedReport(page, 'Report of a project manager');
    await page.goto(shareableLink);
    await expect(page.getByText('1:00:00').first()).toBeVisible();
    await expect(page.getByText('7:00:00')).toHaveCount(0);
});

test('test that employees do not see the project manager filter', async ({ employee }) => {
    await goToReportingDetailed(employee.page);
    await employee.page.getByRole('button', { name: 'Add filter' }).click();
    const option = (name: string) => employee.page.getByRole('menuitem', { name, exact: true });
    await expect(option('Projects')).toBeVisible();
    await expect(option('Project managers')).toHaveCount(0);
});
