# mod_quantumstudio — starter Moodle activity plugin

Embeds your Quantum Experiment Studio in a Moodle course and lets students
save circuits and run simulations through your backend.

## Install
1. Site administration > Plugins > Install plugins > upload `mod_quantumstudio.zip`
   (or copy the `quantumstudio` folder to `<moodle>/mod/quantumstudio/`).
2. Click through the upgrade screen (creates the DB tables).
3. Site administration > Plugins > Activity modules > Quantum Studio:
   set Studio URL, Simulation backend URL and API key.
4. In a course: Turn editing on > Add an activity > Quantum Studio.

Requires Moodle 4.2+.

## Where to edit what
| I want to...                          | Edit                                      |
|---------------------------------------|-------------------------------------------|
| Change page layout                    | view.php, templates/view.mustache         |
| Add teacher settings per activity     | mod_form.php + db/install.xml + lib.php   |
| Change backend endpoint/format        | classes/external/run_simulation.php       |
| Add a new browser<->Moodle action     | amd/src/app.js + new class in classes/external/ + db/services.php |
| Change texts                          | lang/en/quantumstudio.php                 |
| Add DB tables                         | db/install.xml (+ db/upgrade.php on changes) |

## Activity modes

The plugin supports two modes in **Activity settings**:

- **Studio** keeps the original free practice/circuit-saving behavior.
- **Circuit assignment** adds a teacher answer in JSON format, an optional
  deadline, a maximum grade, student submissions, automatic comparison, and
  Moodle gradebook integration.

To create an assignment:

1. Add or edit a Quantum Studio activity.
2. Choose **Circuit assignment**.
3. Paste the pre-built expected circuit as valid JSON.
4. Set the deadline and maximum grade.
5. Students build and save a circuit, then select **Submit assignment**.
6. Moodle compares the latest saved circuit structurally with the teacher
   answer, awards the full grade for an exact match or zero for a mismatch,
   and stores the result in `quantumstudio_submissions`.

Teachers can review submissions and manually override the grade and feedback
from the activity page. Object key order is ignored during comparison, while
array order and circuit values remain significant.

After ANY change to db/*.php, lang files or version.php: bump `$plugin->version`
in version.php and visit Site administration > Notifications. Clear caches
(Site administration > Development > Purge caches) after editing templates/lang.

## JavaScript
`amd/build/app.min.js` is currently an unminified copy of `amd/src/app.js` so it works
without any tooling. When you edit `amd/src/app.js`, either copy it to `amd/build/app.min.js`
again, or run Moodle's `grunt amd` for proper builds.

## Notes for your backend
Moodle calls `POST {apiurl}/simulate` with `{"circuit": {...}, "shots": 1024}` and a
`Authorization: Bearer <apikey>` header, and returns your JSON response to the studio.
If your backend is on localhost/private IP, allow it in Site administration > General >
Security > HTTP security (cURL blocked hosts / allowed ports).

## TODO before production
- Privacy provider: implement export/delete of user data (classes/privacy/provider.php).
- Backup/restore support (backup/moodle2/...).
- Grading (gradebook integration), completion, logging events.
- Unit tests (tests/) and Behat tests.
