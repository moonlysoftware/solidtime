import { expect } from '@playwright/test';
import type { Page } from '@playwright/test';
import { PLAYWRIGHT_BASE_URL } from '../playwright/config';
import { test, type TestContext } from '../playwright/fixtures';
import {
    createPlaceholderMemberViaImportApi,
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

const uniqueName = (name: string) => `${name} ${Math.floor(1 + Math.random() * 100000)}`;

async function goToTeams(page: Page) {
    await page.goto(PLAYWRIGHT_BASE_URL + '/members');
    await page.getByRole('tab', { name: 'Teams' }).click();
}

async function createMemberTeamViaApi(ctx: TestContext, name: string, memberIds: string[]) {
    const response = await ctx.request.post(
        `${PLAYWRIGHT_BASE_URL}/api/v1/organizations/${ctx.orgId}/member-teams`,
        { data: { name, member_ids: memberIds } }
    );
    expect(response.status()).toBe(201);
    return (await response.json()).data as { id: string; name: string };
}

/**
 * Two members with one time entry each: the owner and a placeholder
 */
async function createMembersWithTimeEntries(ctx: TestContext) {
    const placeholderName = uniqueName('Former');
    await createPlaceholderMemberViaImportApi(ctx, placeholderName);
    const members = await getMembersViaApi(ctx);
    const placeholder = members.find((member) => member.name === placeholderName)!;
    await createTimeEntryViaApi(ctx, { description: 'Entry of the owner', duration: '1h' });
    await createTimeEntryViaApi(
        { ...ctx, memberId: placeholder.id },
        { description: 'Entry of the placeholder', duration: '2h' }
    );
    return { ownerId: ctx.memberId, placeholderId: placeholder.id };
}

test('test that creating, updating and deleting a team works', async ({ page }) => {
    const name = uniqueName('Team');
    const newName = uniqueName('Renamed team');
    const table = page.getByTestId('member_team_table');
    const dialog = page.getByRole('dialog');

    await goToTeams(page);
    await expect(table).toContainText('No teams found');

    // Create, a team needs a name and at least one member
    await page.getByRole('button', { name: 'Create team' }).click();
    const createButton = dialog.getByRole('button', { name: 'Create Team' });
    await dialog.getByLabel('Team name').fill(name);
    await expect(createButton).toBeDisabled();
    await dialog.getByRole('button', { name: 'Select members' }).click();
    await page.getByRole('option').filter({ hasText: 'John Doe' }).click();
    await page.keyboard.press('Escape');
    await expect(dialog.getByTestId('member_team_selected_members')).toHaveText('John Doe');
    await createButton.click();
    await expect(table).toContainText(name);
    await expect(table).toContainText('John Doe');

    // Update
    await page.getByRole('button', { name: 'Edit Team ' + name }).click();
    await expect(dialog.getByLabel('Team name')).toHaveValue(name);
    await dialog.getByLabel('Team name').fill(newName);
    await dialog.getByRole('button', { name: 'Update Team' }).click();
    await expect(table).toContainText(newName);

    // Delete
    await page.getByRole('button', { name: 'Delete Team ' + newName }).click();
    await dialog.getByRole('button', { name: 'Delete Team' }).click();
    await expect(table).toContainText('No teams found');
});

test('test that the detailed report can be filtered by one or more teams', async ({
    page,
    ctx,
}) => {
    const { ownerId, placeholderId } = await createMembersWithTimeEntries(ctx);
    const ownerTeam = await createMemberTeamViaApi(ctx, uniqueName('A team'), [ownerId]);
    const formerTeam = await createMemberTeamViaApi(ctx, uniqueName('B team'), [placeholderId]);
    const ownerEntry = page.getByText('Entry of the owner').first();
    const placeholderEntry = page.getByText('Entry of the placeholder').first();
    const filter = page.getByTestId('member_team_filter');

    await goToReportingDetailed(page);
    await expect(ownerEntry).toBeVisible();
    await expect(placeholderEntry).toBeVisible();

    await openReportingFilter(page, 'Teams');
    await Promise.all([
        waitForDetailedReportingUpdate(page),
        page.getByRole('option').filter({ hasText: ownerTeam.name }).click(),
    ]);
    await expect(ownerEntry).toBeVisible();
    await expect(page.getByText('Entry of the placeholder')).toHaveCount(0);
    await expect(filter).toContainText(ownerTeam.name);

    await Promise.all([
        waitForDetailedReportingUpdate(page),
        page.getByRole('option').filter({ hasText: formerTeam.name }).click(),
    ]);
    await expect(ownerEntry).toBeVisible();
    await expect(placeholderEntry).toBeVisible();
    await expect(filter).toContainText(`${ownerTeam.name}, ${formerTeam.name}`);
});

test('test that a shared report keeps the team filter of the overview', async ({ page, ctx }) => {
    const { ownerId } = await createMembersWithTimeEntries(ctx);
    const team = await createMemberTeamViaApi(ctx, uniqueName('Team'), [ownerId]);

    await goToReporting(page);
    await expect(page.getByText('3:00:00').first()).toBeVisible();
    await openReportingFilter(page, 'Teams');
    await Promise.all([
        waitForReportingUpdate(page),
        page.getByRole('option').filter({ hasText: team.name }).click(),
    ]);
    await page.keyboard.press('Escape');
    await expect(page.getByText('3:00:00')).toHaveCount(0);
    await expect(page.getByText('1:00:00').first()).toBeVisible();

    const { shareableLink } = await saveAsSharedReport(page, uniqueName('Report'));
    await page.goto(shareableLink);
    await expect(page.getByText('1:00:00').first()).toBeVisible();
    await expect(page.getByText('3:00:00')).toHaveCount(0);
});

test('test that employees do not see teams', async ({ employee }) => {
    await goToReportingDetailed(employee.page);
    await employee.page.getByRole('button', { name: 'Add filter' }).click();
    const option = (name: string) => employee.page.getByRole('menuitem', { name, exact: true });
    await expect(option('Projects')).toBeVisible();
    await expect(option('Teams')).toHaveCount(0);
});
