// What app/config/sql/ipeer_samples_data.sql puts in the test database. Each
// test starts from this data (see support/db.ts). If the seed file changes,
// update these values.

export const PASSWORD = 'ipeeripeer';

// How the class list, the group pages and the CSV imports name a student.
export type Person = { readonly name: string; readonly number: string };

export const USERS = {
  superAdmin: 'root',
  admin: 'admin2',
  // A second account of the admin role, for a merge of two admins.
  adminAlt: 'admin1',
  instructor1: 'instructor1',
  instructor2: 'instructor2',
  tutor: 'tutor2',
  student: 'redshirt0001',
} as const;

// What the navigation bar shows for each account. The User model builds
// full_name from the first and last name, and falls back to the username when
// both are empty, which is why admin2 shows as its username.
export const FULL_NAMES: Record<keyof typeof USERS, string> = {
  superAdmin: 'Super Admin',
  admin: 'admin2',
  adminAlt: 'admin1',
  instructor1: 'Instructor 1',
  instructor2: 'Instructor 2',
  tutor: 'Tutor 2',
  student: 'Ed Student',
};

// iPeer refuses to save an instructor or an admin that has no faculty, so a
// spec that changes a role to one of those has to pick one of these.
export const FACULTIES = ['Applied Science', 'Science'] as const;

// studentCount is the number of students the course home page shows.
export const COURSES = {
  mech328: {
    id: '1',
    name: 'MECH 328',
    title: 'Mechanical Engineering Design Project',
    studentCount: 13,
  },
  apsc201: {
    id: '2',
    name: 'APSC 201',
    title: 'Technical Communication',
    studentCount: 15,
  },
  cpsc101: {
    id: '3',
    name: 'CPSC 101',
    title: 'Connecting with Computer Science',
    studentCount: 2,
  },
  cpsc404: {
    id: '4',
    name: 'CPSC 404',
    title: 'Advanced Software Engineering',
    studentCount: 0,
  },
} as const;

// The full name is what iPeer shows in page titles and course lists.
export function fullName(course: { name: string; title: string }): string {
  return `${course.name} - ${course.title}`;
}

// The courses a student is enrolled in decide which group chooser lists them,
// so the enrolment is part of the fact. Matt is in two courses. The pages
// mark the elements of a person with the user id, such as #point6 and
// data-evaluator-id="6", so the tests find a person by the id, not the name.
// One row per student reads as a table, so Prettier leaves it as it is.
// prettier-ignore
export const STUDENTS = {
  ed: { id: '5', username: 'redshirt0001', name: 'Ed Student', number: '65498451', courses: ['mech328'] },
  alex: { id: '6', username: 'redshirt0002', name: 'Alex Student', number: '65468188', courses: ['mech328'] },
  matt: { id: '7', username: 'redshirt0003', name: 'Matt Student', number: '98985481', courses: ['mech328', 'apsc201'] },
  chris: { id: '8', username: 'redshirt0004', name: 'Chris Student', number: '16585158', courses: ['cpsc101'] },
  johnny: { id: '9', username: 'redshirt0005', name: 'Johnny Student', number: '81121651', courses: ['apsc201'] },
  travis: { id: '10', username: 'redshirt0006', name: 'Travis Student', number: '87800283', courses: ['apsc201'] },
  damien: { id: '13', username: 'redshirt0009', name: 'Damien Student', number: '84188465', courses: ['mech328'] },
  jennifer: { id: '15', username: 'redshirt0011', name: 'Jennifer Student', number: '48877031', courses: ['mech328'] },
  edna: { id: '17', username: 'redshirt0013', name: 'Edna Student', number: '37116036', courses: ['mech328'] },
  // redshirt0025 in APSC 201 is also called Jonathan Student, so a class list
  // check finds this one by student number.
  jonathan: { id: '19', username: 'redshirt0015', name: 'Jonathan Student', number: '90938044', courses: ['mech328'] },
  denny: { id: '18', username: 'redshirt0014', name: 'Denny Student', number: '76035030', courses: ['apsc201'] },
  trevor: { id: '23', username: 'redshirt0019', name: 'Trevor Student', number: '89947048', courses: ['apsc201'] },
  // redshirt0024 is also called Michael Student, but is in MECH 328, so the
  // name is unambiguous inside APSC 201.
  michael: { id: '24', username: 'redshirt0020', name: 'Michael Student', number: '39823059', courses: ['apsc201'] },
  vanHong: { id: '27', username: 'redshirt0023', name: 'Van Hong Student', number: '40289059', courses: ['apsc201'] },
  geoff: { id: '30', username: 'redshirt0026', name: 'Geoff Student', number: '27879030', courses: ['apsc201'] },
  bill: { id: '26', username: 'redshirt0022', name: 'Bill Student', number: '19524032', courses: ['mech328'] },
  hui: { id: '31', username: 'redshirt0027', name: 'Hui Student', number: '10186039', courses: ['mech328'] },
  bowinn: { id: '32', username: 'redshirt0028', name: 'Bowinn Student', number: '19803030', courses: ['mech328'] },
  joe: { id: '33', username: 'redshirt0029', name: 'Joe Student', number: '51516498', courses: ['mech328'] },
} as const;

// A tutor is attached to a course apart from the student enrolments, so the
// course home page lists them in their own column. Tutor 1 and Tutor 2 tutor
// MECH 328. Tutor 3 tutors APSC 201 and CPSC 101 but not MECH 328, which is
// why the enrolment specs add them there.
export const TUTORS = {
  tutor1: { id: '35', username: 'tutor1', name: 'Tutor 1' },
  tutor2: { id: '36', username: 'tutor2', name: 'Tutor 2' },
  tutor3: { id: '37', username: 'tutor3', name: 'Tutor 3' },
} as const;

// A student or tutor of the seed, by the user id and the name the pages show.
export type Member = { readonly id: string; readonly name: string };

// The two groups of MECH 328, with the full names of their members. Matt is in
// both groups, and Tutor 1 is a member of Reapers.
export const MECH328_GROUPS = {
  reapers: {
    id: '1',
    name: 'Reapers',
    members: ['Ed Student', 'Alex Student', 'Matt Student', 'Tutor 1'],
  },
  lazyEngineers: {
    id: '2',
    name: 'Lazy Engineers',
    members: ['Hui Student', 'Bowinn Student', 'Joe Student', 'Matt Student'],
  },
} as const;

// The permissions editor addresses a role by its id, so the id is part of
// the seed data a spec depends on, not only the name.
export const ROLES = {
  superadmin: '1',
  admin: '2',
  instructor: '3',
  tutor: '4',
  student: '5',
} as const;

// Two permissions of the instructor role, with the access the seed gives them.
export const INSTRUCTOR_PERMISSIONS = {
  permissionsEditor: {
    name: 'controllers/accesses/view',
    seeded: { Create: 'Deny', Read: 'Deny', Update: 'Deny', Delete: 'Deny' },
  },
  mixedEvaluations: {
    name: 'controllers/mixevals/index',
    seeded: { Create: 'Allow', Read: 'Allow', Update: 'Allow', Delete: 'Allow' },
  },
} as const;
