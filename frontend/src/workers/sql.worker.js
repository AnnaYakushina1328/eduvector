import initSqlJs from 'sql.js'
import wasmUrl from 'sql.js/dist/sql-wasm.wasm?url'

self.onmessage = async ({ data }) => {
  let db, statement
  try {
    const SQL = await initSqlJs({ locateFile: () => wasmUrl })
    db = new SQL.Database()
    db.run(data.setup)
    const tables = []
    const names = db.exec("SELECT name, sql FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name LIMIT 30")[0]?.values || []
    for (const [name, definition] of names) {
      const escaped = '"' + name.replaceAll('"', '""') + '"'
      const sample = db.exec(`SELECT * FROM ${escaped} LIMIT 20`)[0]
      const fields = db.exec(`PRAGMA table_info(${escaped})`)[0]?.values || []
      tables.push({name, definition, columns: fields.map(f => f[1]), types: fields.map(f => f[2]), rows: (sample?.values || []).map(row=>row.map(v=>typeof v==='string'?v.slice(0,1000):v instanceof Uint8Array?`[BLOB: ${v.length}]`:v))})
    }
    if (data.inspect) { self.postMessage({tables}); return }
    const results = []
    for (const stmt of db.iterateStatements(data.code)) {
      statement = stmt
      const columns = stmt.getColumnNames(), rows = []
      let truncated = false
      while (stmt.step()) {
        if (rows.length >= 100) { truncated = true; break }
        rows.push(stmt.get().map(v => typeof v === 'string' ? v.slice(0, 1000) : v instanceof Uint8Array ? `[BLOB: ${v.length}]` : v))
      }
      results.push({ columns, rows, truncated, changed: db.getRowsModified() })
      if (results.length >= 10) break
    }
    self.postMessage({ results, tables })
  } catch (e) { self.postMessage({ error: String(e.message || e) }) }
  finally { if (statement) { try { statement.free() } catch { /* iterator may already free */ } } if (db) db.close() }
}
