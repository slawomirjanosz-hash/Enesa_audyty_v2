# Persistent documents and recovery

Private business files use the `local` disk. Its root must be inside a persistent
volume. `PRIVATE_STORAGE_ROOT` overrides the default `storage/app/private` root.
`documents:prepare-storage` runs before migrations and the web process. If Railway
provides a volume mount, startup refuses a private root outside that mount.

ENESA retains its existing `/app/storage/app/private/documents` volume. Its complete
private root is `/app/storage/app/private/documents/private`. This avoids detaching
the volume or putting the application into an unbounded maintenance mode. The
bootstrap copies and hashes legacy files once, without overwriting conflicting
files or removing originals. A completion marker prevents future deployments from
reimporting files subsequently deleted by users. Keep the pre-migration Railway
snapshot and original directory tree until recovery has been reviewed.

All document paths in the database remain relative and unchanged. Project/audit
uploads, ISO files, company logos and contract files now use the same persistent
private root. Temporary converters remain outside durable business storage.

`php artisan documents:recover-copies` reports original ISO bytes available in the
database. `--apply` restores only missing files whose decoded bytes match the
recorded size, verifies SHA-256, and preserves document records and approvals.
It never regenerates historical documents or invents missing signed contracts.
Files with neither an original nor a database copy require a verified external
original/backup; do not silently replace them with a newly generated document.

Daily, weekly and monthly Railway volume backups cover the application volumes
and database volumes. Kancelaria's order files use S3, independently of its
Postgres volume; database volume backups do not themselves back up S3 objects.

Runtime uses FrankenPHP classic mode through `deploy/web.sh`, with a public-only
document root and four PHP threads by default (`PHP_THREADS`). No long-running
Laravel worker mode is enabled, so request permissions and session state do not
persist between requests. Railway terminates external TLS.

Account emails contain only expiring, single-use password broker links. Ordinary
mail retains the requested BCC. Account/reset messages instead send an audit copy
without the authentication URL, so copying mail cannot grant account access.
