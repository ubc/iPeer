import { expect, test } from '../support/test';
import { expectAccessDenied, flashMessage, goodMessage, login } from '../support/helpers';
import { COURSES, FACULTIES, ROLES, STUDENTS, USERS } from '../support/seed';
import { classListUserId, expectInClassList } from '../support/users';
import { ACCESS, USER } from '../support/messages';

// The add and edit user forms, as an instructor and a faculty admin see them,
// and that students and tutors do not get them.

const COURSE = COURSES.mech328.id; // taught by instructor1

test('an instructor edits a student of their course', async ({ page }) => {
  await login(page, USERS.instructor1);
  const id = await classListUserId(page, COURSE, STUDENTS.ed);
  await page.goto(`/users/edit/${id}/${COURSE}`);

  // Instructors give only the student and tutor roles.
  await expect(page.getByLabel('Primary Role').locator('option')).toHaveText(['tutor', 'student']);
  await expect(page.locator(`#course_${COURSE} option`)).toHaveText(['none', 'tutor', 'student']);
  await expect(page.locator(`#course_${COURSE}`)).toHaveValue('5');

  await page.getByLabel('First Name').fill('Edna');
  await page.getByRole('button', { name: 'Save' }).click();
  await expect(goodMessage(page)).toHaveText(USER.updated);

  await expectInClassList(page, COURSE, { ...STUDENTS.ed, name: 'Edna Student' });
});

test('an instructor adds a new student to their course', async ({ page }) => {
  await login(page, USERS.instructor1);
  await page.goto(`/users/add/${COURSE}`);
  await page.getByLabel('Username', { exact: true }).fill('newstudent');
  await page.getByLabel('First Name').fill('New');
  await page.getByLabel('Last Name').fill('Student');
  await page.getByLabel('Student Number').fill('12345678');
  await page.getByRole('button', { name: 'Save', exact: true }).click();
  await expect(goodMessage(page)).toContainText('User successfully created!');

  await expectInClassList(page, COURSE, { name: 'New Student', number: '12345678' });
});

test('a faculty admin picks from their own faculty, for users without one', async ({ page }) => {
  await login(page, USERS.admin); // in the second faculty only
  const faculty = page.locator('#FacultyFaculty');

  await page.goto('/users/add');
  await expect(faculty.locator('option')).toHaveText([FACULTIES[1]]);
  await page.goto(`/users/edit/${STUDENTS.ed.id}`);
  await expect(faculty.locator('option')).toHaveText([FACULTIES[1]]);

  // instructor2 is in both faculties, instructor1 only in the first.
  await page.goto('/users/edit/3');
  await expect(page.getByLabel('Username', { exact: true })).toHaveValue(USERS.instructor2);
  await expect(faculty).toHaveCount(0);
  await page.goto('/users/edit/2');
  await expect(flashMessage(page)).toHaveText(
    'Error: You do not have permission to edit this user'
  );
});

for (const username of [STUDENTS.alex.username, USERS.tutor]) {
  test(`${username} cannot open or post the user forms`, async ({ page }) => {
    await login(page, username);
    const editPath = `/users/edit/${STUDENTS.ed.id}`;

    for (const path of ['/users/add', editPath]) {
      await page.goto(path);
      await expectAccessDenied(page);
    }

    const response = await page.request.post(editPath, {
      headers: { Referer: page.url() },
      form: {
        'data[User][id]': STUDENTS.ed.id,
        'data[User][first_name]': 'Changed',
        'data[Role][RolesUser][role_id]': ROLES.student,
      },
    });
    expect(await response.text()).toContain(ACCESS.deniedStart);

    await login(page, USERS.superAdmin);
    await page.goto(editPath);
    await expect(page.getByLabel('First Name')).toHaveValue('Ed');
  });
}

test('the user page shows when the user last signed in', async ({ page }) => {
  await login(page, USERS.superAdmin);
  // The cell after the header, in the same row.
  const lastSignedIn = page.locator('th', { hasText: 'Last Signed In' }).locator('+ td');

  await page.goto(`/users/view/${STUDENTS.alex.id}`);
  await expect(lastSignedIn).toHaveText('Unknown');

  await login(page, STUDENTS.alex.username);
  await login(page, USERS.superAdmin);
  await page.goto(`/users/view/${STUDENTS.alex.id}`);
  await expect(lastSignedIn).toHaveText(/^20\d\d-\d\d-\d\d \d\d:\d\d:\d\d$/);
});
