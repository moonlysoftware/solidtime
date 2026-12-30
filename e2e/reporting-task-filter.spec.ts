import { expect } from '@playwright/test';
import { test } from '../playwright/fixtures';
import {
    archiveProjectViaApi,
    createProjectViaApi,
    createTaskViaApi,
    createTimeEntryViaApi,
    markTaskDoneViaApi,
} from './utils/api';
import { goToReportingDetailed, openReportingFilter } from './utils/reporting';

// Each test registers a new user and creates test data via the API
test.describe.configure({ timeout: 45000 });

test('test that tasks with the same name can be told apart by their project', async ({
    page,
    ctx,
}) => {
    for (const name of ['Website', 'Webshop']) {
        const project = await createProjectViaApi(ctx, { name });
        const task = await createTaskViaApi(ctx, { name: 'Design', project_id: project.id });
        await createTimeEntryViaApi(ctx, {
            description: `${name} entry`,
            duration: '1h',
            projectId: project.id,
            taskId: task.id,
        });
    }

    await goToReportingDetailed(page);
    await openReportingFilter(page, 'Tasks');
    const options = page.getByRole('option');
    await expect(options).toHaveText(['No Task', /Design\s*Webshop/, /Design\s*Website/]);

    // The project can be searched as well
    await page.getByPlaceholder('Search for a Task...').fill('website');
    await expect(options).toHaveText([/Design\s*Website/]);
    await options.click();
    await page.keyboard.press('Escape');
    await expect(page.getByText('Website entry').first()).toBeVisible();
    await expect(page.getByText('Webshop entry')).toHaveCount(0);
});

test('test that the task filter only shows tasks that are relevant', async ({ page, ctx }) => {
    const website = await createProjectViaApi(ctx, { name: 'Website' });
    const webshop = await createProjectViaApi(ctx, { name: 'Webshop' });
    const old = await createProjectViaApi(ctx, { name: 'Old project' });
    await createTaskViaApi(ctx, { name: 'Design', project_id: website.id });
    const done = await createTaskViaApi(ctx, { name: 'Finished', project_id: website.id });
    await markTaskDoneViaApi(ctx, done);
    await createTaskViaApi(ctx, { name: 'Payments', project_id: webshop.id });
    await createTaskViaApi(ctx, { name: 'Legacy', project_id: old.id });
    await archiveProjectViaApi(ctx, old);

    await goToReportingDetailed(page);
    const options = page.getByRole('option');

    // Done tasks and tasks of archived projects are hidden at first
    await openReportingFilter(page, 'Tasks');
    await expect(options).toHaveText(['No Task', /Design/, /Payments/]);
    await page.getByRole('button', { name: 'Show done and archived tasks (2)' }).click();
    await expect(options).toHaveText(['No Task', /Design/, /Finished/, /Legacy/, /Payments/]);
    await page.getByRole('button', { name: 'Hide done and archived tasks' }).click();
    await page.keyboard.press('Escape');

    // Only the tasks of the selected projects
    await openReportingFilter(page, 'Projects');
    await options.filter({ hasText: 'Website' }).click();
    await page.keyboard.press('Escape');
    await openReportingFilter(page, 'Tasks');
    await expect(options).toHaveText(['No Task', /Design/]);
    await expect(
        page.getByRole('button', { name: 'Show done and archived tasks (1)' })
    ).toBeVisible();
});

test('test that the project and task filter show the color of the project', async ({
    page,
    ctx,
}) => {
    const project = await createProjectViaApi(ctx, { name: 'Website' });
    await createTaskViaApi(ctx, { name: 'Design', project_id: project.id });
    const [red, green, blue] = [1, 3, 5].map((i) => parseInt(project.color.slice(i, i + 2), 16));

    await goToReportingDetailed(page);
    for (const filter of ['Projects', 'Tasks'] as const) {
        await openReportingFilter(page, filter);
        // Not for "No Project" and "No Task"
        await expect(page.getByRole('option')).toHaveCount(2);
        await expect(page.getByTestId('multiselect_color')).toHaveCSS(
            'background-color',
            `rgb(${red}, ${green}, ${blue})`
        );
        await page.keyboard.press('Escape');
        await expect(page.getByRole('option')).toHaveCount(0);
    }
});
