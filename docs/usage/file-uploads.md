## File uploads

Uploaded files are stored on the `uploads.disk` (default `local`), each up to
`uploads.max_size` kilobytes (default 10240), and kept in the submission's
`files` column, apart from the answers. They are served through signed links
that stay valid for `uploads.link_days` days (default 7), so a notification mail
can link to them for someone without an account. Add middleware to
`uploads.middleware` to put the links behind a login as well. The files go
once their submission is deleted for good, by hand or after
[its retention](showing-answers.md#how-long-submissions-are-kept).
