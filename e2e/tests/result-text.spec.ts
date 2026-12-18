import { expect, test } from '../support/test';
import type { TestDatabase } from '../support/db';
import { login } from '../support/helpers';
import { STUDENTS, USERS } from '../support/seed';

// The result pages show the text and the name of a student as they typed it.

const TYPED = '<b id="typed">Great</b> work & "ideas" <3';
const NAME = '<i class="typed-name">Ed</i> & "Co"';

// The seed has submissions of Matt (user 7) about Ed (user 5) for events 1 to
// 3, and survey answers of user 17 for event 5. User 7 is in survey group set
// 3, of survey event 4.
async function typeText({ connection }: TestDatabase): Promise<void> {
  for (const [table, column] of [
    ['evaluation_simples', 'comment'],
    ['evaluation_rubrics', 'comment'],
    ['evaluation_rubric_details', 'criteria_comment'],
    ['survey_inputs', 'response_text'],
  ]) {
    await connection.query('UPDATE ?? SET ?? = ?', [table, column, TYPED]);
  }
  await connection.query(
    'UPDATE evaluation_mixeval_details SET question_comment = ? WHERE question_comment IS NOT NULL',
    [TYPED]
  );
  await connection.query(
    `UPDATE users JOIN roles_users ON roles_users.user_id = users.id
        SET users.first_name = ? WHERE roles_users.role_id = 5`,
    [NAME]
  );
  // The survey group page shows the answer to a text question.
  await connection.query("UPDATE questions SET type = 'S' WHERE id = 1");
  // Students see their results.
  await connection.query(
    `UPDATE events SET auto_release = 1, due_date = NOW() - INTERVAL 3 DAY,
        release_date_end = NOW() - INTERVAL 2 DAY,
        result_release_date_begin = NOW() - INTERVAL 1 DAY,
        result_release_date_end = NOW() + INTERVAL 1 DAY
      WHERE id IN (1, 2, 3)`
  );
  await connection.query('UPDATE evaluation_simples SET release_status = 1, grade_release = 1');
  for (const table of ['evaluation_rubrics', 'evaluation_mixevals']) {
    await connection.query('UPDATE ?? SET comment_release = 1, grade_release = 1', [table]);
  }
  for (const table of ['evaluation_rubric_details', 'evaluation_mixeval_details']) {
    await connection.query('UPDATE ?? SET comment_release = 1', [table]);
  }
}

for (const [name, username, path] of [
  ['simple', USERS.instructor1, '/evaluations/viewEvaluationResults/1/1'],
  ['rubric', USERS.instructor1, '/evaluations/viewEvaluationResults/2/1/Detail'],
  ['mixed', USERS.instructor1, '/evaluations/viewEvaluationResults/3/1/Detail'],
  ['survey', USERS.superAdmin, '/evaluations/viewEvaluationResults/5/17'],
  ['survey group', USERS.instructor1, '/surveygroups/edit/3/1'],
  ['student simple', STUDENTS.ed.username, '/evaluations/studentViewEvaluationResult/1/1'],
  ['student rubric', STUDENTS.ed.username, '/evaluations/studentViewEvaluationResult/2/1'],
  ['student mixed', STUDENTS.ed.username, '/evaluations/studentViewEvaluationResult/3/1'],
] as const) {
  test(`the ${name} results show text as it was typed`, async ({ page, testDatabase }) => {
    await typeText(testDatabase);
    await login(page, username);
    await page.goto(path);
    await expect(page.locator('body')).toContainText(TYPED);
    await expect(page.locator('#typed')).toHaveCount(0);
    await expect(page.locator('body')).toContainText(NAME);
    await expect(page.locator('.typed-name')).toHaveCount(0);
  });
}

test('pages show titles and names of a course, event and group as they were typed', async ({
  page,
  testDatabase: { connection },
}) => {
  const title = '<i class="typed-title">A</i> & "B"';
  await connection.query('UPDATE courses SET title = ? WHERE id = 1', [title]);
  await connection.query('UPDATE events SET title = ?', [title]);
  await connection.query('UPDATE mixevals SET name = ?', [title]);
  await connection.query('UPDATE simple_evaluations SET name = ?', [title]);
  await connection.query('UPDATE surveys SET name = ?', [title]);

  const check = async (path: string) => {
    await page.goto(path);
    await expect(page.locator('body'), path).toContainText(title);
    await expect(page.locator('.typed-title'), path).toHaveCount(0);
  };
  await login(page, USERS.superAdmin);
  // This page also lists the groups, so check it before they have the title.
  await check('/evaluations/view/1');
  await connection.query('UPDATE `groups` SET group_name = ?', [title]);
  for (const path of [
    '/home',
    '/courses/home/1',
    '/courses/view/1',
    '/events/view/1',
    '/groups/view/1',
    '/evaluations/viewEvaluationResults/1/1',
    '/evaluations/viewEvaluationResults/2/1/Detail',
    '/evaluations/viewGroupSubmissionDetails/1/1',
    '/mixevals/view/1',
    '/simpleevaluations/view/1',
    '/surveys/view/1',
  ]) {
    await check(path);
  }

  await login(page, STUDENTS.ed.username);
  for (const path of [
    '/home',
    '/evaluations/makeEvaluation/1/1',
    '/evaluations/makeEvaluation/2/1',
    '/evaluations/makeEvaluation/3/1',
    '/evaluations/makeEvaluation/4',
  ]) {
    await check(path);
  }
});
