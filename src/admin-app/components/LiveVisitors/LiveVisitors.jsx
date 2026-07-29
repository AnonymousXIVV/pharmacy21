import React, { useState, useEffect, useCallback } from 'react';
import { statusClass, getCountryFlag, ROLE } from '../../shared';
import { fetchLiveVisitors, updateLeadApi } from '../../adminApi';

const POLL_MS = 10000;

function timeAgo(isoStr) {
  if (!isoStr) return '—';
  const diff = Math.floor((Date.now() - new Date(isoStr + (isoStr.endsWith('Z') ? '' : 'Z')).getTime()) / 1000);
  if (diff < 5)  return 'just now';
  if (diff < 60) return `${diff}s ago`;
  return `${Math.floor(diff / 60)}m ago`;
}

const ATTENDED_STAGES = ['In Call', 'In Chat'];

export default function LiveVisitors({ data, showNotification }) {
  const [visitors, setVisitors]       = useState([]);
  const [loading, setLoading]         = useState(true);
  const [assignModal, setAssignModal] = useState(null); // leadId
  const [assignAgentId, setAssignAgentId] = useState('');
  const [tick, setTick]               = useState(0); // forces timeAgo re-render

  const agents = (data?.users || []).filter(u => u.role === ROLE.AGENT || u.role === 'agent');

  const load = useCallback(async () => {
    try {
      const res = await fetchLiveVisitors();
      setVisitors(res.visitors || []);
    } catch (_) {} finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    load();
    const pollId = setInterval(load, POLL_MS);
    const tickId = setInterval(() => setTick(t => t + 1), 5000);
    return () => { clearInterval(pollId); clearInterval(tickId); };
  }, [load]);

  const setStage = async (leadId, stage) => {
    try {
      await updateLeadApi(leadId, { stage });
      showNotification(`Status set to ${stage}`);
      await load();
    } catch (_) {
      showNotification('Could not update status');
    }
  };

  const doAssign = async (leadId) => {
    if (!assignAgentId) return;
    const agent = agents.find(a => String(a.id) === String(assignAgentId));
    try {
      await updateLeadApi(leadId, { agent_id: Number(assignAgentId) });
      showNotification(`Assigned to ${agent?.name || 'agent'}`);
      setAssignModal(null);
      setAssignAgentId('');
      await load();
    } catch (_) {
      showNotification('Assignment failed');
    }
  };

  const unattended = visitors.filter(v => !ATTENDED_STAGES.includes(v.stage));
  const attended   = visitors.filter(v =>  ATTENDED_STAGES.includes(v.stage));

  if (loading) {
    return (
      <div style={{ padding: 40, textAlign: 'center', color: '#848E9C' }}>
        <div style={{ fontSize: 28, marginBottom: 8 }}>⏳</div>
        Loading live visitors…
      </div>
    );
  }

  if (visitors.length === 0) {
    return (
      <div style={{ padding: 40, textAlign: 'center', color: '#848E9C' }}>
        <div style={{ fontSize: 36, marginBottom: 12 }}>🌐</div>
        <div style={{ fontWeight: 600, fontSize: 15, color: '#EAECEF', marginBottom: 6 }}>No one online right now</div>
        <div style={{ fontSize: 13 }}>
          Clients who log into the portal appear here within seconds of activity.
        </div>
      </div>
    );
  }

  const renderCard = (v) => {
    const isAttended = ATTENDED_STAGES.includes(v.stage);
    const isAssigning = assignModal === v.id;

    return (
      <div
        key={v.id}
        style={{
          background: '#2A2E36',
          border: `1px solid ${isAttended ? '#2e4a3e' : '#4a2e2e'}`,
          borderLeft: `3px solid ${isAttended ? '#45d2a0' : '#F6465D'}`,
          borderRadius: 10,
          padding: '14px 16px',
          display: 'flex',
          flexDirection: 'column',
          gap: 10,
        }}
      >
        {/* Header row */}
        <div style={{ display: 'flex', alignItems: 'center', gap: 10 }}>
          {/* Online dot */}
          <span style={{
            width: 8, height: 8, borderRadius: '50%',
            background: isAttended ? '#45d2a0' : '#F6465D',
            flexShrink: 0,
            boxShadow: `0 0 5px ${isAttended ? '#45d2a0' : '#F6465D'}`,
          }} />

          {/* Name + email */}
          <div style={{ flex: 1, minWidth: 0 }}>
            <div style={{ fontWeight: 700, fontSize: 14, color: '#EAECEF', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>
              {v.name || v.email}
            </div>
            <div style={{ fontSize: 11, color: '#848E9C', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>
              {v.email}
            </div>
          </div>

          {/* Status chip */}
          <span className={`aax-status-chip ${statusClass(v.stage)}`} style={{ fontSize: 11, padding: '2px 8px', flexShrink: 0 }}>
            {v.stage}
          </span>
        </div>

        {/* Meta row */}
        <div style={{ display: 'flex', gap: 16, fontSize: 12, color: '#848E9C', flexWrap: 'wrap' }}>
          <span>{getCountryFlag('', v.country)} {v.country || '—'}</span>
          {v.agentName && <span>👤 {v.agentName}</span>}
          <span style={{ marginLeft: 'auto', color: '#5e6b7b' }}>🕐 {timeAgo(v.lastSeenAt)}</span>
        </div>

        {/* Actions — only on unattended leads */}
        {!isAttended && (
          <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', marginTop: 2 }}>
            {/* Assign to Agent */}
            {!isAssigning ? (
              <button
                onClick={() => { setAssignModal(v.id); setAssignAgentId(''); }}
                style={actionBtnStyle('#444A55')}
              >
                👤 Assign to Agent
              </button>
            ) : (
              <div style={{ display: 'flex', gap: 6, alignItems: 'center', flexWrap: 'wrap' }}>
                <select
                  value={assignAgentId}
                  onChange={e => setAssignAgentId(e.target.value)}
                  style={{ background: '#363B44', border: '1px solid #444A55', borderRadius: 6, color: '#EAECEF', fontSize: 12, padding: '4px 8px' }}
                >
                  <option value="">— Pick agent —</option>
                  {agents.map(a => (
                    <option key={a.id} value={a.id}>{a.name}</option>
                  ))}
                </select>
                <button onClick={() => doAssign(v.id)} disabled={!assignAgentId} style={actionBtnStyle('#F0B90B', '#363B44')}>
                  ✓ Confirm
                </button>
                <button onClick={() => setAssignModal(null)} style={actionBtnStyle('#444A55')}>
                  ✕
                </button>
              </div>
            )}

            {/* I'll Call */}
            <button
              onClick={() => setStage(v.id, 'In Call')}
              style={actionBtnStyle('#e8844a')}
            >
              📞 I'll Call
            </button>

            {/* I'll Chat */}
            <button
              onClick={() => setStage(v.id, 'In Chat')}
              style={actionBtnStyle('#4a9ee8')}
            >
              💬 I'll Chat
            </button>
          </div>
        )}

        {/* For attended — show who is handling + option to release */}
        {isAttended && (
          <div style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: 12 }}>
            <span style={{ color: '#45d2a0' }}>
              {v.stage === 'In Call' ? '📞 On a call' : '💬 In chat'}
              {v.agentName ? ` with ${v.agentName}` : ''}
            </span>
            <button
              onClick={() => setStage(v.id, 'In Line')}
              style={{ ...actionBtnStyle('#444A55'), fontSize: 11, padding: '2px 8px', marginLeft: 'auto' }}
            >
              Release
            </button>
          </div>
        )}
      </div>
    );
  };

  return (
    <div style={{ padding: 24 }}>
      {/* Summary bar */}
      <div style={{ display: 'flex', gap: 16, marginBottom: 20, flexWrap: 'wrap' }}>
        <div style={statCardStyle}>
          <div style={{ fontSize: 24, fontWeight: 700, color: '#EAECEF' }}>{visitors.length}</div>
          <div style={{ fontSize: 11, color: '#848E9C', marginTop: 2 }}>Online now</div>
        </div>
        <div style={statCardStyle}>
          <div style={{ fontSize: 24, fontWeight: 700, color: unattended.length > 0 ? '#F6465D' : '#45d2a0' }}>
            {unattended.length}
          </div>
          <div style={{ fontSize: 11, color: '#848E9C', marginTop: 2 }}>Need attention</div>
        </div>
        <div style={statCardStyle}>
          <div style={{ fontSize: 24, fontWeight: 700, color: '#45d2a0' }}>{attended.length}</div>
          <div style={{ fontSize: 11, color: '#848E9C', marginTop: 2 }}>Being handled</div>
        </div>
        <div style={{ marginLeft: 'auto', display: 'flex', alignItems: 'center' }}>
          <span style={{ fontSize: 11, color: '#5e6b7b' }}>Updates every 10s</span>
        </div>
      </div>

      {/* Needs Attention */}
      {unattended.length > 0 && (
        <div style={{ marginBottom: 24 }}>
          <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginBottom: 12 }}>
            <span style={{ width: 8, height: 8, borderRadius: '50%', background: '#F6465D', display: 'inline-block', boxShadow: '0 0 6px #F6465D' }} />
            <span style={{ fontWeight: 700, fontSize: 13, color: '#F6465D', textTransform: 'uppercase', letterSpacing: '0.5px' }}>
              Needs Attention ({unattended.length})
            </span>
          </div>
          <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(340px, 1fr))', gap: 10 }}>
            {unattended.map(renderCard)}
          </div>
        </div>
      )}

      {/* Being Handled */}
      {attended.length > 0 && (
        <div>
          <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginBottom: 12 }}>
            <span style={{ width: 8, height: 8, borderRadius: '50%', background: '#45d2a0', display: 'inline-block' }} />
            <span style={{ fontWeight: 700, fontSize: 13, color: '#45d2a0', textTransform: 'uppercase', letterSpacing: '0.5px' }}>
              Being Handled ({attended.length})
            </span>
          </div>
          <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(340px, 1fr))', gap: 10 }}>
            {attended.map(renderCard)}
          </div>
        </div>
      )}
    </div>
  );
}

const actionBtnStyle = (bg, color = '#EAECEF') => ({
  background: bg,
  color,
  border: 'none',
  borderRadius: 6,
  padding: '5px 11px',
  fontSize: 12,
  fontWeight: 600,
  cursor: 'pointer',
  whiteSpace: 'nowrap',
});

const statCardStyle = {
  background: '#2A2E36',
  border: '1px solid #3C4754',
  borderRadius: 10,
  padding: '12px 20px',
  minWidth: 90,
  textAlign: 'center',
};
