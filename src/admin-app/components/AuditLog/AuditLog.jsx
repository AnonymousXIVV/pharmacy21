import React, { useState, useContext, useMemo } from 'react';
import { DataContext } from '../../App';
import { deleteAuditEntryApi, clearAuditLogApi } from '../../adminApi';

const AuditLog = () => {
  const { auditLog, setAuditLog } = useContext(DataContext);
  const [searchQuery, setSearchQuery] = useState('');
  const [clearing, setClearing] = useState(false);

  const filteredLogs = useMemo(() => {
    const base = (auditLog || []).map((log) => ({
      ...log,
      timestamp: log.timestamp instanceof Date ? log.timestamp : new Date(log.timestamp),
    }));
    base.sort((a, b) => (b.timestamp?.getTime?.() || 0) - (a.timestamp?.getTime?.() || 0));
    if (!searchQuery) return base;
    const q = searchQuery.toLowerCase();
    return base.filter((log) => {
      const haystack = `${log.admin || ''} ${log.action || ''} ${log.details || ''}`.toLowerCase();
      return haystack.includes(q);
    });
  }, [auditLog, searchQuery]);

  const handleDeleteEntry = async (log) => {
    if (!window.confirm('Delete this audit log entry?')) return;
    try {
      await deleteAuditEntryApi(log.id);
      if (setAuditLog) setAuditLog(prev => prev.filter(e => e.id !== log.id));
    } catch (err) {
      alert('Could not delete entry: ' + (err.message || 'Unknown error'));
    }
  };

  const handleClearAll = async () => {
    if (!window.confirm('Clear the ENTIRE audit log? This cannot be undone.')) return;
    setClearing(true);
    try {
      await clearAuditLogApi();
      if (setAuditLog) setAuditLog([]);
    } catch (err) {
      alert('Could not clear audit log: ' + (err.message || 'Unknown error'));
    } finally {
      setClearing(false);
    }
  };

  return (
    <div id="audit-log-section" className="aax-admin-section">
      <h2>📋 Audit & Activity Logs</h2>

      <div
        className="search-container"
        style={{ display: 'flex', flexWrap: 'wrap', gap: 8, alignItems: 'center', marginBottom: 12 }}
      >
        <input
          type="search"
          id="audit-log-search"
          className="aax-search-input"
          placeholder="🔍  Search by admin, action, details…"
          value={searchQuery}
          onChange={(e) => setSearchQuery(e.target.value)}
          style={{ flex: '1 1 240px', minWidth: 220 }}
        />

        {searchQuery && (
          <button
            type="button"
            onClick={() => setSearchQuery('')}
            style={{
              padding: '8px 12px',
              background: 'transparent',
              border: '1px solid #ff646440',
              color: '#ff6464',
              borderRadius: 6,
              fontSize: 12,
              cursor: 'pointer',
            }}
          >
            ✕ Clear
          </button>
        )}

        {(auditLog || []).length > 0 && (
          <button
            type="button"
            onClick={handleClearAll}
            disabled={clearing}
            style={{
              padding: '8px 14px',
              background: 'rgba(246,70,93,0.12)',
              border: '1px solid #F6465D55',
              color: '#F6465D',
              borderRadius: 6,
              fontSize: 12,
              fontWeight: 600,
              cursor: clearing ? 'not-allowed' : 'pointer',
              whiteSpace: 'nowrap',
            }}
          >
            {clearing ? 'Clearing…' : '🗑 Clear All'}
          </button>
        )}
      </div>

      <div className="aax-admin-table-container" style={{ maxHeight: '500px', overflowY: 'auto' }}>
        <table className="aax-admin-table">
          <thead>
            <tr>
              <th>📅 Timestamp</th>
              <th>👤 Admin</th>
              <th>⚙️ Action</th>
              <th>📝 Details</th>
              <th style={{ width: 60 }}></th>
            </tr>
          </thead>
          <tbody id="audit-log-tbody">
            {filteredLogs.length === 0 ? (
              <tr>
                <td
                  colSpan="5"
                  style={{ textAlign: 'center', padding: '32px', color: '#a3adc0' }}
                >
                  No audit logs found.
                </td>
              </tr>
            ) : (
              filteredLogs.map((log) => (
                <tr key={log.id || `${log.timestamp?.getTime?.()}-${log.action}`}>
                  <td style={{ fontSize: '0.85rem' }}>
                    {log.timestamp instanceof Date && !isNaN(log.timestamp)
                      ? log.timestamp.toLocaleString()
                      : '—'}
                  </td>
                  <td>
                    <strong>{log.admin}</strong>
                  </td>
                  <td>
                    <code
                      style={{
                        fontSize: '0.85rem',
                        background: '#444A55',
                        padding: '2px 6px',
                        borderRadius: '3px',
                      }}
                    >
                      {log.action}
                    </code>
                  </td>
                  <td style={{ fontSize: '0.9rem', color: '#b5bac1' }}>{log.details}</td>
                  <td style={{ textAlign: 'center' }}>
                    <button
                      title="Delete this entry"
                      onClick={() => handleDeleteEntry(log)}
                      style={{
                        background: 'none',
                        border: '1px solid #F6465D55',
                        color: '#F6465D',
                        borderRadius: 4,
                        padding: '2px 7px',
                        fontSize: 11,
                        cursor: 'pointer',
                      }}
                    >
                      🗑
                    </button>
                  </td>
                </tr>
              ))
            )}
          </tbody>
        </table>
      </div>
    </div>
  );
};

export default AuditLog;
