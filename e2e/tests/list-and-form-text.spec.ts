import { expect, test } from '../support/test';
import { login } from '../support/helpers';
import { COURSES, STUDENTS, USERS } from '../support/seed';

// The lists and forms that build their rows with JavaScript show names as they were typed.

test('the lists show titles and names as they were typed', async ({
  page,
  testDatabase: { connection },
}) => {
  const title = '<i class="typed-title">A</i> & "B"';
  await connection.query('UPDATE `groups` SET group_name = ?', [title]);
  await connection.query('UPDATE mixevals SET name = ?', [title]);
  await connection.query('UPDATE simple_evaluations SET name = ?', [title]);
  await connection.query('UPDATE surveys SET name = ?', [title]);
  await connection.query('UPDATE users SET first_name = ? WHERE username = ?', [
    title,
    STUDENTS.ed.username,
  ]);

  const check = async (path: string) => {
    await page.goto(path);
    await expect(page.locator('body'), path).toContainText(title);
    await expect(page.locator('.typed-title'), path).toHaveCount(0);
  };
  await login(page, USERS.superAdmin);
  // The heading of this page has the event title, so check it before that changes.
  await check('/evaluations/view/1');
  // The debug panel prints queries and data, which the checks above must not find.
  await expect(page.locator('#debugsection')).toHaveCount(0);
  await connection.query('UPDATE events SET title = ?', [title]);
  for (const path of [
    '/events/index/1',
    '/groups/index/1',
    '/mixevals',
    '/simpleevaluations',
    '/surveys',
    '/users',
  ]) {
    await check(path);
  }
  await connection.query('UPDATE courses SET title = ? WHERE id = 1', [title]);
  await check('/courses');
});

test('the class list asks for the student by name before it drops them', async ({
  page,
  testDatabase: { connection },
}) => {
  const name = '<i class="typed-title">A</i> & "B"';
  await connection.query('UPDATE users SET first_name = ? WHERE username = ?', [
    name,
    STUDENTS.ed.username,
  ]);
  await login(page, USERS.superAdmin);
  await page.goto('/users/goToClassList/1');
  await page.getByRole('cell', { name }).first().click();
  let question = '';
  page.once('dialog', (dialog) => {
    question = dialog.message();
    return dialog.dismiss();
  });
  await page.getByRole('link', { name: 'Drop', exact: true }).click();
  expect(question).toContain(name);
  await expect(page.locator('.typed-title')).toHaveCount(0);
});

test('the Drop question of an instructor has the name of the student', async ({ page }) => {
  await login(page, USERS.instructor1);
  await page.goto('/users/goToClassList/1');
  await page.getByRole('cell', { name: STUDENTS.ed.name, exact: true }).click();
  let question = '';
  page.once('dialog', (dialog) => {
    question = dialog.message();
    return dialog.dismiss();
  });
  await page.getByRole('link', { name: 'Drop', exact: true }).click();
  expect(question).toBe(`Are you sure you want to drop ${STUDENTS.ed.name} from the course?`);
});

test('the course form adds and removes people whose names have quotes and tags', async ({
  page,
  testDatabase: { connection },
}) => {
  const first = `O'Brien "<i class="typed-title">x</i>`;
  await connection.query(
    "UPDATE users SET first_name = ?, last_name = username WHERE username IN ('instructor1', 'tutor1')",
    [first]
  );
  await login(page, USERS.superAdmin);
  await page.goto('/courses/edit/1');
  for (const [add, list, username] of [
    ['Add Instructor', 'instructors', 'instructor1'],
    ['Add Tutor', 'tutors', 'tutor1'],
  ]) {
    const name = `${first} ${username}`;
    const rows = page.locator(`#${list} div[id^="${list}List"]`);
    const boxes = rows.locator('input[type=text]');
    const names = () =>
      boxes.evaluateAll((inputs) => inputs.map((input) => (input as HTMLInputElement).value));
    const row = rows.filter({ has: page.locator(`input[value*="${username}"]`) });
    await expect(row).toHaveCount(1);
    await row.getByRole('link', { name: 'X' }).click();
    expect(await names()).not.toContain(name);

    await page.locator(`#${list} select`).selectOption({ label: name });
    await page.getByRole('link', { name: add }).click();
    expect(await names()).toContain(name);
    await rows.last().getByRole('link', { name: 'X' }).click();
    expect(await names()).not.toContain(name);
  }
  await expect(page.locator('.typed-title')).toHaveCount(0);
});

test('the move form and the evaluation list show names and descriptions as text', async ({
  page,
  testDatabase: { connection },
}) => {
  const first = '<i class="typed-title">x</i>';
  await connection.query('UPDATE users SET first_name = ? WHERE username = ?', [
    first,
    STUDENTS.matt.username,
  ]);
  await connection.query(
    "UPDATE simple_evaluations SET description = 'One\r<br/>Two' WHERE id = 1"
  );
  await login(page, USERS.superAdmin);

  await page.goto('/courses/move');
  await page.locator('#CourseSourceCourses').selectOption(COURSES.mech328.id);
  // Survey event 4 has an answer of Matt.
  await page.locator('#CourseSourceSurveys').selectOption('4');
  await expect(page.locator('#CourseSubmitters')).toContainText(`${first} Student`);
  await expect(page.locator('.typed-title')).toHaveCount(0);

  await page.goto('/simpleevaluations');
  await expect(page.getByRole('cell', { name: 'One Two', exact: true })).toBeVisible();
});
