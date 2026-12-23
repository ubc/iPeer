import { expect, test } from '../support/test';

// Only the front controller (/index.php) runs as PHP; other .php paths get 404.
// The SAML URLs under /public/saml/ end in .php but are app routes.

for (const path of ['/app/config/database.php', '/vendor/autoload.php', '/app/webroot/index.php']) {
  test(`${path} gets 404`, async ({ request }) => {
    const response = await request.get(path, { maxRedirects: 0 });

    expect(response.status()).toBe(404);
  });
}

test('/public/saml/ URLs reach the app', async ({ request }) => {
  const response = await request.get('/public/saml/metadata.php', { maxRedirects: 0 });

  // The app answers even without SAML settings; nginx's own 404 page names nginx.
  expect(await response.text()).not.toContain('<center>nginx');
});

test('/index.php still runs the app', async ({ request }) => {
  const response = await request.get('/index.php', { maxRedirects: 0 });

  // Logged out, the app shows the login page or redirects to it. Either way it
  // is the app that answers, not the 404 of the rule above.
  expect([200, 302]).toContain(response.status());
});

test('an unknown action asks for a login first', async ({ request }) => {
  const response = await request.get('/courses/nosuchaction', { maxRedirects: 0 });

  expect(response.status()).toBe(302);
  expect(response.headers()['location']).toMatch(/\/login$/);
});

test('the search pages ask for a login', async ({ request }) => {
  const response = await request.get('/searchs/index', { maxRedirects: 0 });

  expect(response.status()).toBe(302);
  expect(response.headers()['location']).toMatch(/\/login$/);
});

test('the path picks the page, not a url parameter', async ({ request }) => {
  const response = await request.get('/healthz?url=login');

  expect(await response.text()).toBe('OK');
});
