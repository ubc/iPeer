import { expect, test, type Page } from '../support/test';
import { expectClassSize } from '../support/courses';
import {
  expectLoginRefused,
  fixture,
  flashMessage,
  goodMessage,
  labelledTable,
  login,
  notCsvFile,
} from '../support/helpers';
import { COURSES, PASSWORD, STUDENTS, USERS } from '../support/seed';
import {
  classListUserId,
  expectInClassList,
  expectNotInClassList,
  insertEnrolment,
} from '../support/users';
import { UPLOAD, USER } from '../support/messages';

// Ported from app/tests/cases/system/import_users.test.php.
// The CSV files are the ones the old tests used.

// newClass_APSC201.csv lists the students APSC 201 starts with, Ed, who is a
// MECH 328 student, and this account, which the seed data does not have.
const NEW_STUDENT = { username: 'username11', name: 'New Student', number: '12345678' };

// oldClass_APSC201.csv lists exactly the students APSC 201 starts with.
const SEEDED_CLASS_FILE = 'oldClass_APSC201.csv';

type ImportFile = string | { name: string; mimeType: string; buffer: Buffer };

// Submits the import form of the page that is open.
async function submitImport(
  page: Page,
  file: ImportFile,
  removeOldStudents = false
): Promise<void> {
  await page.locator('input[type="file"]').setInputFiles(file);
  if (removeOldStudents) {
    await page.getByLabel('Remove old students').check();
  }
  await page.getByRole('button', { name: 'Import' }).click();
}

async function importUsers(
  page: Page,
  courseId: string,
  file: ImportFile,
  removeOldStudents = false
): Promise<void> {
  await page.goto(`/users/import/${courseId}`);
  await submitImport(page, file, removeOldStudents);
}

test('an import of a file type that is not allowed is refused and creates no user', async ({
  page,
}) => {
  await login(page, USERS.superAdmin);

  await importUsers(page, COURSES.apsc201.id, notCsvFile('users'));
  await expect(flashMessage(page)).toHaveText(UPLOAD.wrongExtension);

  await expectClassSize(page, COURSES.apsc201.id, COURSES.apsc201.studentCount);
});

test('a CSV import creates new users, updates existing ones and enrols them all', async ({
  page,
}) => {
  await login(page, USERS.superAdmin);

  // Rename Ed first, so that the import has a change to save: the file has
  // his seeded name. The class list matches names as case-insensitive
  // substrings, so the temporary name must not contain "ed Student".
  const edId = await classListUserId(page, COURSES.mech328.id, STUDENTS.ed);
  await page.goto(`/users/edit/${edId}`);
  await page.getByLabel('First Name').fill('Temporary');
  await page.getByRole('button', { name: 'Save' }).click();
  await expect(goodMessage(page)).toHaveText(USER.updated);
  await expectInClassList(page, COURSES.mech328.id, { ...STUDENTS.ed, name: 'Temporary Student' });

  await page.goto(`/users/import/${COURSES.apsc201.id}`);

  await submitImport(page, fixture('newClass_APSC201.csv'));
  await expect(goodMessage(page)).toHaveText(USER.imported);

  // The summary separates the account the file introduced from the accounts
  // that already existed. Ed is a MECH 328 student the file names, so the
  // import updates him rather than creating him.
  await expect(
    labelledTable(page, 'User(s) created successfully:').getByRole('cell', {
      name: NEW_STUDENT.username,
      exact: true,
    })
  ).toBeVisible();
  await expect(
    labelledTable(page, 'User(s) updated successfully:').getByRole('cell', {
      name: STUDENTS.ed.username,
      exact: true,
    })
  ).toBeVisible();

  await expectInClassList(page, COURSES.apsc201.id, NEW_STUDENT);
  // Under his name from the file, so the import saved it.
  await expectInClassList(page, COURSES.apsc201.id, STUDENTS.ed);
  await expectClassSize(page, COURSES.apsc201.id, COURSES.apsc201.studentCount + 2);
});

test('an import that removes old students makes the class list match the file', async ({
  page,
  testDatabase,
}) => {
  await login(page, USERS.superAdmin);

  await insertEnrolment(testDatabase, COURSES.apsc201.id, STUDENTS.chris.username);
  await expectInClassList(page, COURSES.apsc201.id, STUDENTS.chris);

  await importUsers(page, COURSES.apsc201.id, fixture(SEEDED_CLASS_FILE), true);
  await expect(goodMessage(page)).toHaveText(USER.imported);

  // Chris is not in the file, so the import drops him; the students the file
  // does list stay enrolled.
  await expectNotInClassList(page, COURSES.apsc201.id, STUDENTS.chris);
  await expectInClassList(page, COURSES.apsc201.id, STUDENTS.geoff);
  await expectClassSize(page, COURSES.apsc201.id, COURSES.apsc201.studentCount);
});

test('an import leaves staff accounts and existing passwords as they are', async ({
  page,
  testDatabase: { connection },
}) => {
  const accounts = async () => {
    const [rows] = await connection.query(
      'SELECT username, first_name, email, password FROM users WHERE username IN (?, ?) ORDER BY username',
      [USERS.superAdmin, STUDENTS.ed.username]
    );
    return rows as { username: string; first_name: string; email: string; password: string }[];
  };
  const before = await accounts();

  await login(page, USERS.instructor1);
  await importUsers(page, COURSES.mech328.id, {
    name: 'class.csv',
    mimeType: 'text/csv',
    buffer: Buffer.from(
      [USERS.superAdmin, STUDENTS.ed.username]
        .map((username) => `${username},Imported,Name,999,new@example.com,newpassword`)
        .join('\n')
    ),
  });
  await expect(goodMessage(page)).toHaveText(USER.imported);

  expect(await accounts()).toEqual(
    before.map((row) =>
      row.username === STUDENTS.ed.username
        ? { ...row, first_name: 'Imported', email: 'new@example.com' }
        : row
    )
  );
});

function usersCsv(...rows: string[]): ImportFile {
  return { name: 'users.csv', mimeType: 'text/csv', buffer: Buffer.from(rows.join('\n')) };
}

// One file creates a user and lists an existing student: the new user gets
// the password of the file, and the student keeps the old one.
test('an import sets the password of new users only', async ({ page }) => {
  const newUsername = 'importpassword1';
  await login(page, USERS.instructor1);
  await importUsers(
    page,
    COURSES.mech328.id,
    usersCsv(
      `${newUsername},Imported,Name,700011,,newpassword`,
      `${STUDENTS.ed.username},Ed,Student,${STUDENTS.ed.number},,newpassword`
    )
  );
  await expect(goodMessage(page)).toHaveText(USER.imported);

  await login(page, newUsername, 'newpassword');
  await expectLoginRefused(page, STUDENTS.ed.username, 'newpassword');
  await login(page, STUDENTS.ed.username, PASSWORD);
});

test('an import that fails removes no students from the course', async ({
  page,
  testDatabase: { connection },
}) => {
  await login(page, USERS.superAdmin);
  // The student number is too long for the database.
  const row = `${STUDENTS.ed.username},Ed,Student,${'9'.repeat(40)}`;
  await importUsers(page, COURSES.mech328.id, usersCsv(row), true);
  await expect(flashMessage(page)).toContainText('Error: Unable to import users');
  await expectClassSize(page, COURSES.mech328.id, COURSES.mech328.studentCount);
  const [rows] = await connection.query('SELECT student_no FROM users WHERE username = ?', [
    STUDENTS.ed.username,
  ]);
  expect(rows).toEqual([{ student_no: STUDENTS.ed.number }]);
});

test('an import with a bad row changes nothing, and blank lines are not bad rows', async ({
  page,
}) => {
  await login(page, USERS.superAdmin);
  const good = 'importrow,Import,Row,700003';
  await importUsers(
    page,
    COURSES.mech328.id,
    usersCsv(good, '', ',Ed,Student', `${STUDENTS.ed.username},Ed,Student,1,,,,extra`),
    true
  );
  await expect(flashMessage(page)).toHaveText(
    'Error: Nothing was imported. These rows have no username or too many columns: 3, 4.'
  );
  await expectClassSize(page, COURSES.mech328.id, COURSES.mech328.studentCount);

  await importUsers(page, COURSES.mech328.id, usersCsv(good, '', ',,,', ''));
  await expect(goodMessage(page)).toHaveText(USER.imported);
  await expectClassSize(page, COURSES.mech328.id, COURSES.mech328.studentCount + 1);
});

test('an import from the user list can have a course or none', async ({ page }) => {
  await login(page, USERS.superAdmin);
  const open = async () => {
    await page.goto('/users');
    await page.getByRole('link', { name: 'Import User', exact: true }).click();
  };

  await open();
  await submitImport(page, usersCsv('importnone,Import,None,700001'));
  await expect(goodMessage(page)).toHaveText(USER.imported);
  await expect(page.getByRole('link', { name: 'Back to Users' })).toBeVisible();
  await expectClassSize(page, COURSES.mech328.id, COURSES.mech328.studentCount);

  await open();
  await page.getByLabel('Into iPeer Course').selectOption(COURSES.apsc201.id);
  await submitImport(page, usersCsv('importcourse,Import,Course,700002'));
  await expect(goodMessage(page)).toHaveText(USER.imported);
  await expectInClassList(page, COURSES.apsc201.id, {
    name: 'Import Course',
    number: '700002',
  });
});

test('an import into a course of another instructor is refused', async ({ page }) => {
  await login(page, USERS.instructor1);
  await page.goto('/users/import');
  await page.getByLabel('Into iPeer Course').evaluate((list, id) => {
    const select = list as HTMLSelectElement;
    select.add(new Option('Other', id, true, true));
  }, COURSES.apsc201.id);
  await submitImport(page, usersCsv('importother,Import,Other,700003'));
  await expect(flashMessage(page)).toHaveText('Error: That course does not exist.');
});

test('an import goes only into the course of its page', async ({ page }) => {
  await login(page, USERS.superAdmin);
  await page.goto(`/users/import/${COURSES.apsc201.id}`);
  await page.locator('input[type="hidden"][name="data[Course][Course]"]').evaluate((input, id) => {
    (input as HTMLInputElement).value = id;
  }, COURSES.mech328.id);
  await submitImport(page, fixture('newClass_APSC201.csv'));
  await expect(goodMessage(page)).toHaveText(USER.imported);
  await expectInClassList(page, COURSES.apsc201.id, NEW_STUDENT);
  await expectNotInClassList(page, COURSES.mech328.id, NEW_STUDENT);
});
