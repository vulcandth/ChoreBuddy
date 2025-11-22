# ChoreBuddy

Lightweight PHP/MySQL MVP that tracks household chores for COP4813 semester project

## Database setup

```powershell
# Rebuild tables
cmd /c "C:\xampp\mysql\bin\mysql.exe -u root chorebuddy < database\schema.sql"

# Seed reference data (admin/parent/child + sample chores)
cmd /c "C:\xampp\mysql\bin\mysql.exe -u root chorebuddy < database\seed.sql"
```

Update credentials to match your environment or add a `config/db.local.php` file that returns an array overriding host/user/password.
