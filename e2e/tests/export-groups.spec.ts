import { readFile } from 'fs/promises';
import { expect, test, type Page } from '../support/test';
import { flashMessage, login } from '../support/helpers';
import { insertRow, NOW } from '../support/insert';
import { COURSES, USERS } from '../support/seed';

// The CSV exports of the groups and of the survey groups of a course. The
// seed data has groups 1 and 2, and survey group set 3, in MECH 328.

async function downloadCsv(page: Page): Promise<string[]> {
  const [download] = await Promise.all([
    page.waitForEvent('download'),
    page.getByRole('button', { name: 'Export' }).click(),
  ]);
  return (await readFile(await download.path(), 'utf8')).split('\n');
}

test('an instructor exports the chosen groups of their course', async ({ page, testDatabase }) => {
  const otherGroup = await insertRow(testDatabase, 'groups', {
    group_num: 1,
    group_name: 'Other course',
    course_id: COURSES.apsc201.id,
    creator_id: 1,
    created: NOW,
    modified: NOW,
  });
  await insertRow(testDatabase, 'groups_members', { group_id: otherGroup, user_id: 8 });

  await login(page, USERS.instructor1);
  await page.goto(`/groups/export/${COURSES.mech328.id}`);
  await page.locator('input[name="file_name"]').fill('groups');
  await page.locator('#all_groups').selectOption(['Reapers']);
  await page.getByRole('button', { name: 'Assign' }).click();
  // A group of another course is left out.
  await page.locator('#selected_groups').evaluate((list, id) => {
    (list as HTMLSelectElement).add(new Option('Other course', id));
  }, otherGroup);
  // An instructor may not see usernames, so the form has no such field, and
  // a posted one is left out.
  await expect(page.locator('input[name="include_usernames"]')).toHaveCount(0);
  await page.locator('#frm').evaluate((form) => {
    form.insertAdjacentHTML(
      'beforeend',
      '<input type="hidden" name="include_usernames" value="on">'
    );
  });

  const lines = await downloadCsv(page);
  expect(lines[0]).toBe('Group Number,Group Name,Student No,First Name,Last Name');
  // Ed, Alex, Matt and a tutor.
  expect(lines).toHaveLength(5);
  for (const line of lines.slice(1)) expect(line).toMatch(/^1,Reapers,/);
  expect(lines.join('\n')).toContain('Ed,Student');
});

test('an instructor exports the chosen fields of a survey group set', async ({ page }) => {
  const open = async () => {
    await page.goto(`/surveygroups/export/${COURSES.mech328.id}`);
    await page.getByLabel('Export Filename').fill('teams');
  };
  await login(page, USERS.instructor1);
  await open();
  let lines = await downloadCsv(page);
  expect(lines[0]).toBe('Group #,Student No,First Name,Last Name');
  // Three groups of four students.
  expect(lines).toHaveLength(13);
  expect(lines.filter((line) => line.startsWith('3,'))).toHaveLength(4);

  // A field that the form does not offer is left out.
  await open();
  for (const label of ['Group #', 'Student No', 'Last Name'])
    await page.getByLabel(label).uncheck();
  await page.getByLabel('Student No').evaluate((box) => {
    (box as HTMLInputElement).value = 'email';
    (box as HTMLInputElement).checked = true;
  });
  lines = await downloadCsv(page);
  expect(lines[0]).toBe('First Name');
  expect(lines).toContain('Ed');
  expect(lines.join('\n')).not.toMatch(/[,@]/);

  // So is a group set that it does not offer.
  await open();
  await page.locator('#groupset').evaluate((list) => {
    (list as HTMLSelectElement).options[0].value = '999';
  });
  await page.getByRole('button', { name: 'Export' }).click();
  await expect(flashMessage(page)).toHaveText('Please select a survey group set to export.');
});
