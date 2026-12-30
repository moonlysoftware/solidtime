import { expect } from '@playwright/test';
import type { Page } from '@playwright/test';
import { PLAYWRIGHT_BASE_URL } from '../playwright/config';
import { test, type TestContext } from '../playwright/fixtures';
import { createProjectViaApi, createTaskViaApi } from './utils/api';

// Each test registers a new user and creates test data via the API
test.describe.configure({ timeout: 45000 });

async function createTaskSetViaApi(
    ctx: TestContext,
    name: string,
    taskNames: string[],
    isDefault = false
) {
    const response = await ctx.request.post(
        `${PLAYWRIGHT_BASE_URL}/api/v1/organizations/${ctx.orgId}/task-sets`,
        {
            data: {
                name,
                is_default: isDefault,
                tasks: taskNames.map((taskName) => ({ name: taskName })),
            },
        }
    );
    expect(response.status()).toBe(201);
}

async function createProject(page: Page, name: string, taskSetName?: string) {
    await page.goto(PLAYWRIGHT_BASE_URL + '/projects');
    await page.getByRole('button', { name: 'Create Project' }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByLabel('Project name').fill(name);
    await expect(dialog.getByLabel('Task set')).toContainText('Website');
    if (taskSetName) {
        await dialog.getByLabel('Task set').click();
        await page.getByRole('option', { name: taskSetName }).click();
    }
    await dialog.getByRole('button', { name: 'Create Project' }).click();
    await page.getByTestId('project_table').getByText(name).click();
    await expect(page.getByTestId('task_table')).toBeVisible();
}

test('test that task sets can be created, duplicated, updated and deleted', async ({
    page,
    ctx,
}) => {
    await page.goto(`${PLAYWRIGHT_BASE_URL}/teams/${ctx.orgId}`);
    const section = page.getByTestId('task_sets');
    const items = section.getByRole('listitem');
    const dialog = page.getByRole('dialog');
    await expect(section.getByText('No task sets yet.')).toBeVisible();

    // The first task set is the default one. Enter adds the next task, empty tasks are ignored.
    await section.getByRole('button', { name: 'Create Task Set' }).click();
    await dialog.getByLabel('Task set name').fill('Website');
    await expect(dialog.getByLabel('Use for new projects by default')).toBeChecked();
    await dialog.getByLabel('Task name').fill('Design');
    await dialog.getByLabel('Estimated time').fill('2h');
    await dialog.getByLabel('Task name').press('Enter');
    await page.keyboard.type('Testing');
    await page.keyboard.press('Enter');
    await dialog.getByRole('button', { name: 'Create Task Set' }).click();
    await expect(items).toHaveCount(1);
    await expect(items.first()).toContainText('Default');
    await expect(items.first()).toContainText('Design, Testing');

    // A duplicate has the same tasks, but does not take over the default
    await section.getByRole('button', { name: 'Duplicate Task Set Website' }).click();
    await expect(dialog.getByLabel('Task set name')).toHaveValue('Website (copy)');
    await expect(dialog.getByLabel('Use for new projects by default')).not.toBeChecked();
    await expect(dialog.getByLabel('Estimated time').first()).toHaveValue(/2h/);
    await dialog.getByLabel('Task set name').fill('App');
    await dialog.getByLabel('Task name').nth(1).fill('Release');
    await dialog.getByRole('button', { name: 'Create Task Set' }).click();
    await expect(items).toHaveCount(2);
    await expect(items.first()).toContainText('Design, Release');
    await expect(items.nth(1)).toContainText('Design, Testing');

    // Only one task set is the default
    await section.getByRole('button', { name: 'Edit Task Set App' }).click();
    await dialog.getByLabel('Use for new projects by default').click();
    await dialog.getByRole('button', { name: 'Update Task Set' }).click();
    await expect(items.first()).toContainText('Default');
    await expect(items.nth(1)).not.toContainText('Default');

    await section.getByRole('button', { name: 'Delete Task Set App' }).click();
    await dialog.getByRole('button', { name: 'Delete Task Set' }).click();
    await expect(items).toHaveCount(1);
    await expect(items.first()).toContainText('Website');
});

test('test that new projects get the tasks of the default or the chosen task set', async ({
    page,
    ctx,
}) => {
    await createTaskSetViaApi(ctx, 'Website', ['Design', 'Testing'], true);
    await createTaskSetViaApi(ctx, 'App', ['Release']);
    const table = page.getByTestId('task_table');

    await createProject(page, 'With default');
    await expect(table.getByText('Design')).toBeVisible();
    await expect(table.getByText('Testing')).toBeVisible();
    await expect(table.getByText('Release')).toHaveCount(0);

    await createProject(page, 'With app', 'App');
    await expect(table.getByText('Release')).toBeVisible();
    await expect(table.getByText('Design')).toHaveCount(0);

    await createProject(page, 'Without tasks', 'No task set');
    await expect(table.getByText('No tasks found')).toBeVisible();
});

test('test that the missing tasks of a task set can be added to an existing project', async ({
    page,
    ctx,
}) => {
    const project = await createProjectViaApi(ctx, { name: 'Existing project' });
    await createTaskViaApi(ctx, { name: 'Design', project_id: project.id });
    await createTaskSetViaApi(ctx, 'Website', ['Design', 'Testing'], true);
    await createTaskSetViaApi(ctx, 'Only design', ['Design']);

    await page.goto(`${PLAYWRIGHT_BASE_URL}/projects/${project.id}`);
    await page.getByRole('button', { name: 'Add task set' }).click();
    // Task sets without missing tasks are not shown
    await expect(page.getByRole('menuitem')).toHaveCount(1);
    await page.getByRole('menuitem', { name: 'Website' }).click();
    const table = page.getByTestId('task_table');
    await expect(table.getByText('Testing')).toBeVisible();
    await expect(table.getByText('Design')).toHaveCount(1);
    await expect(page.getByRole('button', { name: 'Add task set' })).toHaveCount(0);

    // A project without time entries can be deleted together with its tasks
    await page.goto(PLAYWRIGHT_BASE_URL + '/projects');
    await page.getByRole('button', { name: 'Actions for Project Existing project' }).click();
    await page.getByRole('menuitem').getByText('Delete').click();
    await expect(page.getByText('Existing project')).toHaveCount(0);
});
