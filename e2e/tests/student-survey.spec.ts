import { expect, test, type Locator, type Page } from '../support/test';
import { flashMessage, goodMessage, login } from '../support/helpers';
import { userId } from '../support/insert';
import { STUDENTS, USERS } from '../support/seed';

// A student fills in a survey. The seeded event "Survey, all Q types" of
// MECH 328 asks one question of each type, is open until the end of next
// year, and Ed has not answered it.

const TITLE = 'Survey, all Q types';
const SURVEY_SAVED = 'Your survey was submitted successfully!';
const INVALID_ID = 'Error: Invalid Id';

// The answers, by the start of each prompt.
const MC = 'Testing out MC';
const CHECKBOXES = 'Testing out checkboxes';
const ONE_LINE = 'Testing out single line answers';
const PARAGRAPH = 'Testing out multi-line long answers';

// The tables of the Surveys section of the home page.
function surveyTable(page: Page, section: 'Due' | 'Submitted'): Locator {
  return page
    .getByRole('region', { name: 'Surveys', exact: true })
    .getByRole('table', { name: section, exact: true });
}

async function openSurvey(page: Page): Promise<number> {
  return test.step(
    `Open the survey ${TITLE}`,
    async () => {
      await page.goto('/home');
      await surveyTable(page, 'Due').getByRole('link', { name: TITLE, exact: true }).click();
      await expect(page).toHaveURL(/\/evaluations\/makeEvaluation\/\d+$/);
      await expect(question(page, MC)).toBeVisible();
      return Number(new URL(page.url()).pathname.split('/').pop());
    },
    { box: true }
  );
}

// The group of one question, named by its number and prompt.
function question(page: Page, prompt: string): Locator {
  return page.getByRole('group', { name: new RegExp(`^\\d+ ${prompt}$`) });
}

async function answerAll(page: Page): Promise<void> {
  await question(page, MC).getByRole('radio', { name: 'B', exact: true }).check();
  await question(page, CHECKBOXES)
    .getByRole('checkbox', { name: 'choose me', exact: true })
    .check();
  await question(page, CHECKBOXES)
    .getByRole('checkbox', { name: 'me please', exact: true })
    .check();
  await question(page, ONE_LINE).getByRole('textbox').fill('one line answer');
  await question(page, PARAGRAPH).getByRole('textbox').fill('a paragraph answer');
}

function submit(page: Page): Locator {
  return page.getByRole('button', { name: 'Submit', exact: true });
}

// The instructor's page of one student's answers. The chosen responses are
// in bold; a text question without an answer shows "-- No Answer --".
async function openAnswers(page: Page, eventId: number, studentId: string): Promise<Locator> {
  await page.goto(`/evaluations/viewEvaluationResults/${eventId}/${studentId}`);
  const answers = page.locator('#SurveyResults');
  await expect(answers.getByRole('heading', { level: 3 }).first()).toBeVisible();
  return answers;
}

test('a student answers each type of question and submits', async ({ page, testDatabase }) => {
  await login(page, STUDENTS.ed.username);
  const eventId = await openSurvey(page);
  await answerAll(page);
  await submit(page).click();

  await expect(goodMessage(page)).toHaveText(SURVEY_SAVED);
  await expect(
    surveyTable(page, 'Submitted').getByRole('cell', { name: TITLE, exact: true })
  ).toBeVisible();
  await expect(
    surveyTable(page, 'Due').getByRole('cell', { name: TITLE, exact: true })
  ).toHaveCount(0);

  await login(page, USERS.instructor1);
  const answers = await openAnswers(
    page,
    eventId,
    await userId(testDatabase, STUDENTS.ed.username)
  );
  await expect(answers.locator('strong.green')).toHaveText(['B', 'choose me', 'me please']);
  await expect(answers.getByText('one line answer', { exact: true })).toBeVisible();
  await expect(answers.getByText('a paragraph answer', { exact: true })).toBeVisible();
});

// The form posts the student's id and the event id with each answer. The
// server uses its own: a changed id does not save answers for another student.
test('a changed student id in the form still saves the answers of the signed-in student', async ({
  page,
  testDatabase,
}) => {
  const alexId = await userId(testDatabase, STUDENTS.alex.username);
  await login(page, STUDENTS.ed.username);
  const eventId = await openSurvey(page);
  await answerAll(page);
  await page.locator('input[type=hidden][name$="[user_id]"]').evaluateAll((inputs, id) => {
    for (const input of inputs) (input as HTMLInputElement).value = id;
  }, alexId);
  await submit(page).click();
  await expect(goodMessage(page)).toHaveText(SURVEY_SAVED);

  await login(page, USERS.instructor1);
  let answers = await openAnswers(page, eventId, await userId(testDatabase, STUDENTS.ed.username));
  await expect(answers.locator('strong.green')).toHaveText(['B', 'choose me', 'me please']);
  answers = await openAnswers(page, eventId, alexId);
  await expect(answers.getByText('-- No Answer --', { exact: true })).toHaveCount(2);
  await expect(answers.locator('strong.green')).toHaveCount(0);
});

test('an answer to a question of another survey is refused', async ({ page }) => {
  await login(page, STUDENTS.ed.username);
  await openSurvey(page);
  await answerAll(page);
  // Question 1 belongs to the other seeded survey.
  await page
    .locator('input[type=hidden][name$="[question_id]"]')
    .first()
    .evaluate((input) => ((input as HTMLInputElement).value = '1'));
  await submit(page).click();

  await expect(flashMessage(page)).toHaveText(INVALID_ID);
  await page.goto('/home');
  await expect(
    surveyTable(page, 'Due').getByRole('link', { name: TITLE, exact: true })
  ).toBeVisible();
});
