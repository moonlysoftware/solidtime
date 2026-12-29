# solidtime - The modern Open-Source TimeTracker

[![GitHub License](https://img.shields.io/github/license/solidtime-io/solidtime?style=flat-square)](https://github.com/solidtime-io/solidtime/blob/main/LICENSE.md)
[![Codecov](https://img.shields.io/codecov/c/github/solidtime-io/solidtime?style=flat-square&logo=codecov)](https://codecov.io/gh/solidtime-io/solidtime)
![GitHub Actions Unit Tests Status](https://img.shields.io/github/actions/workflow/status/solidtime-io/solidtime/phpunit.yml?style=flat-square)
![PHPStan badge](https://img.shields.io/badge/PHPStan-Level_7-blue?style=flat-square&color=blue)

![Screenshot of the solidtime application with header: solidtime - The modern Open-Source Time Tracker](docs/solidtime-banner.png "solidtime Banner")

solidtime is a modern open-source time tracking application for Freelancers and Agencies.

## Features

 - Time tracking: Track your time with a modern and easy-to-use interface
 - Projects: Create and manage projects and assign project members
 - Tasks: Create and manage tasks and assign tasks to projects
 - Clients: Create and manage clients and assign clients to projects
 - Billable rates: Set billable rates for projects, project members, organization members and organizations 
 - Multiple organizations: Create and manage multiple organizations with one account
 - Roles and permissions: Create and manage organizations
 - Import: Import your time tracking data from other time tracking applications (Supported: Toggl, Clockify, Timeentry CSV)

## Self Hosting

If you are looking into self-hosting solidtime, you can find the guides [here](https://docs.solidtime.io/self-hosting/intro)

We also have an examples repository [here](https://github.com/solidtime-io/self-hosting-examples)

If you do not want to self-host solidtime or try it out you can sign up for [solidtime cloud](https://www.solidtime.io/)

## Local Development

The local development environment runs on [Laravel Sail](https://laravel.com/docs/sail) behind a Traefik reverse proxy (see `docker-compose.yml`). Copy `.env.example` to `.env` and start it with `./vendor/bin/sail up -d`. With the default `NGINX_HOST_NAME=solidtime.test` these services are available:

| Service | URL |
| --- | --- |
| solidtime | https://solidtime.test |
| Mailpit (emails) | https://mail.solidtime.test |
| RustFS S3 API (file storage) | https://storage.solidtime.test |
| RustFS admin console | https://storage-management.solidtime.test (login: `sail` / `password`) |
| Playwright UI | https://playwright.solidtime.test |

File storage uses [RustFS](https://rustfs.com), an S3-compatible object storage. The `rustfs-create-bucket` service creates the public `local` bucket on startup.

## Issues & Feature Requests

If you 
* find any **bugs in solidtime**, please feel free to [**open an issue**](https://github.com/solidtime-io/solidtime/issues/new) in this repository, with instructions on how to reproduce the bug. 
* have a **feature request**, please [**create a discussion**](https://github.com/solidtime-io/solidtime/discussions/new?category=feature-requests) in this repository.


> **Do not use AI-generated text in issues, discussions and PR descriptions.**
>
> We are human, so please write in natural language in your issues, discussions, and PR descriptions.
> Don't be a meatproxy. We will ban people who repeatedly violate this rule from further communication on our repositories.


## Contributing

Please open an issue or start a discussion and wait for approval before submitting a pull request. This does not apply to tiny fixes or changes however, please keep in mind that we might not merge PRs for various reasons. 

**If you submit an AI slop pull request (especially without following the proper procedure), you will be banned from future contributions to solidtime.**

To keep that manageable, pull requests from authors who are not vouched are closed automatically, unless they change 50 lines or fewer. To get vouched, open an issue or discussion first and explain how you intend to implement the change. Once we have agreed on the approach, we vouch for you. See [Vouched contributors](./CONTRIBUTING.md#vouched-contributors).

Please read the [CONTRIBUTING.md](./CONTRIBUTING.md) before sumbitting a Pull Request.

We do accept contributions in the [documentation repository](https://github.com/solidtime-io/docs) f.e. to add new self-hosting guides.

## Security

Looking to report a vulnerability? Please refer our [SECURITY.md](./SECURITY.md) file.

## License

This project is open-source and available under the GNU Affero General Public License v3.0 (AGPL v3). Please see the [license file](LICENSE.md) for more information.

### Project and task suggestions

Suggestions use existing project/task/client names. Vectors live in a separate
`project_task_embeddings` table; existing model fields are unchanged.
Configure `GATEWAY_URL`, `GATEWAY_API_KEY`, and `GATEWAY_EMBEDDING_MODEL` (default:
`qwen3-embedding-8b`). The gateway must provide an OpenAI-compatible `/embeddings` endpoint.
Previously assigned work-entry descriptions are indexed as examples in a separate
`time_entry_embeddings` table. Repeated descriptions within the same project reuse a vector. Suggestions
use examples only from entries the requesting user may currently view, and never return their
text. Current assignments and permissions are checked at query time; an entry being edited
is excluded from its own examples.

The database needs pgvector 0.8+ with HNSW support. The local and CI PostgreSQL images include it;
for an existing production database, install pgvector before running `php artisan migrate`.
The migration enables the extension, so its database user needs permission to do that.

Use an asynchronous `QUEUE_CONNECTION` and a running worker. Indexing uses its own queue `embeddings`
(`GATEWAY_QUEUE`), so that it does not delay emails and imports. The worker has to process both, the
default queue first: `php artisan queue:work --queue=default,embeddings`. Without `embeddings` in that
list nothing is indexed.
Run `php artisan embeddings:index` once to verify model access and queue existing projects,
tasks and assigned entry descriptions. Laravel's scheduler runs `embeddings:index --recent`
hourly, scanning
projects, tasks, clients and time entries updated in the last hour using `updated_at` indexes.
An input hash and model check skip unchanged embeddings before calling the gateway.
Project/client name changes also refresh affected tasks and historical examples. Keep Laravel's scheduler running.
If the scheduler misses an hour, run `php artisan embeddings:index` to catch up;
unchanged records are skipped.
The command can also rebuild all vectors after changing the model.

Opening an entry's project/task picker shows up to five suggestions. Nothing is selected
automatically, and the regular picker remains available if the gateway is unavailable.

### Google Calendar suggestions

Users can connect their Google Calendar in their profile settings. Events of their primary calendar
then show up as suggestions in the calendar view. Adding one opens the prefilled time entry form;
nothing is saved before the user submits it. All-day, declined and cancelled events, working
locations, out of office and birthdays are left out.

1. In Google Cloud, enable the Google Calendar API and set the audience of the OAuth app to "Internal".
2. Add the scopes `openid`, `https://www.googleapis.com/auth/userinfo.email` and
   `https://www.googleapis.com/auth/calendar.events.readonly`.
3. Create an OAuth client of type "Web application" with the redirect URI
   `https://<your-domain>/google-calendar/callback`.
4. Set `GOOGLE_CALENDAR_CLIENT_ID` and `GOOGLE_CALENDAR_CLIENT_SECRET`, and run `php artisan migrate`.
   `GOOGLE_CALENDAR_REDIRECT_URI` is only needed when the redirect URI is not on `APP_URL`.

The feature is hidden without these settings. Tokens are stored encrypted. Events are requested from
Google when the calendar is opened and are not stored, only the IDs of added and dismissed events are.
The calendar keeps working without suggestions when Google is unavailable. Admins who impersonate a
user can not see the events of that user.
