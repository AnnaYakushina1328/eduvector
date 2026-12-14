import json
import sqlite3
import sys
import time

p = json.load(sys.stdin)
db = sqlite3.connect(':memory:')
db.setlimit(sqlite3.SQLITE_LIMIT_LENGTH, 1000000)
db.setlimit(sqlite3.SQLITE_LIMIT_SQL_LENGTH, 100000)
db.setlimit(sqlite3.SQLITE_LIMIT_COLUMN, 100)
deadline = time.monotonic() + 1.0
db.set_progress_handler(lambda: int(time.monotonic() > deadline), 1000)

def setup_authorizer(action, a, b, database, source):
    if action in (sqlite3.SQLITE_ATTACH, sqlite3.SQLITE_DETACH, sqlite3.SQLITE_PRAGMA, sqlite3.SQLITE_CREATE_VTABLE, sqlite3.SQLITE_DROP_VTABLE):
        return sqlite3.SQLITE_DENY
    if action == sqlite3.SQLITE_FUNCTION and (b or '').lower() == 'load_extension':
        return sqlite3.SQLITE_DENY
    return sqlite3.SQLITE_OK

def query_authorizer(action, a, b, database, source):
    if action == sqlite3.SQLITE_FUNCTION:
        return sqlite3.SQLITE_DENY if (b or '').lower() == 'load_extension' else sqlite3.SQLITE_OK
    return sqlite3.SQLITE_OK if action in (sqlite3.SQLITE_SELECT, sqlite3.SQLITE_READ, sqlite3.SQLITE_RECURSIVE) else sqlite3.SQLITE_DENY

def emit(data):
    text = json.dumps(data, ensure_ascii=True, allow_nan=False, separators=(',', ':'))
    if len(text) > 7500:
        text = json.dumps({'kind':'query_error','error':'Результат слишком большой.'}, ensure_ascii=True)
    print(text)

try:
    db.set_authorizer(setup_authorizer)
    db.executescript(p['setup'])
    db.executescript(p['fixture'])
except (sqlite3.Error, ValueError):
    emit({'kind':'fixture_error'})
    sys.exit(0)

try:
    db.set_authorizer(query_authorizer)
    cursor = db.execute(p['query'])
    if cursor.description is None:
        raise ValueError('Нужен запрос SELECT.')
    rows = [list(row) for row in cursor.fetchmany(101)]
    if len(rows) > 100:
        raise ValueError('Не более 100 строк.')
    if any(isinstance(v, bytes) for row in rows for v in row):
        raise ValueError('BLOB не поддерживается.')
    emit({'kind':'passed' if rows == p['expected'] else 'wrong','rows':rows})
except (sqlite3.Error, ValueError, OverflowError) as e:
    emit({'kind':'query_error','error':str(e)[:500]})
finally:
    db.close()
