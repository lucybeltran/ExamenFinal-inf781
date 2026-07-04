import React, { useState, useEffect } from 'react';
import { api } from '../context/AuthContext';
import { Shield, Users, Activity, Lock, Unlock, AlertCircle, ChevronLeft, ChevronRight, RefreshCw } from 'lucide-react';

const AdminPanel = () => {
  const [activeTab, setActiveTab] = useState('users'); // 'users' or 'logs'
  const [users, setUsers] = useState([]);
  const [logs, setLogs] = useState([]);
  const [loading, setLoading] = useState(true);

  // Paginación
  const [usersPage, setUsersPage] = useState(1);
  const [usersTotalPages, setUsersTotalPages] = useState(1);
  const [logsPage, setLogsPage] = useState(1);
  const [logsTotalPages, setLogsTotalPages] = useState(1);
  
  const [actionLoading, setActionLoading] = useState(null); // UUID del usuario en acción

  const fetchUsers = async () => {
    try {
      const { data } = await api.get(`/admin/users?page=${usersPage}`);
      setUsers(data.data);
      setUsersTotalPages(data.meta?.last_page || 1);
    } catch (e) {
      console.error(e);
    }
  };

  const fetchLogs = async () => {
    try {
      const { data } = await api.get(`/admin/audit-logs?page=${logsPage}`);
      setLogs(data.data);
      setLogsTotalPages(data.meta?.last_page || 1);
    } catch (e) {
      console.error(e);
    }
  };

  useEffect(() => {
    setLoading(true);
    if (activeTab === 'users') {
      fetchUsers().finally(() => setLoading(false));
    } else {
      fetchLogs().finally(() => setLoading(false));
    }
  }, [activeTab, usersPage, logsPage]);

  const handleToggleBlock = async (uuid) => {
    setActionLoading(uuid);
    try {
      await api.patch(`/admin/users/${uuid}/block`);
      // Recargar lista local
      await fetchUsers();
    } catch (e) {
      alert(e.response?.data?.error || 'Error al cambiar estado del usuario.');
    } finally {
      setActionLoading(null);
    }
  };

  return (
    <div className="dashboard-container animate-fade-in">
      
      {/* HEADER PANEL */}
      <div style={{ display: 'flex', alignItems: 'center', gap: '14px', marginBottom: '32px' }}>
        <div style={{
          background: 'rgba(245, 158, 11, 0.1)',
          width: '48px',
          height: '48px',
          borderRadius: '12px',
          display: 'flex',
          alignItems: 'center',
          justifyContent: 'center',
          color: 'var(--text-warning)'
        }}>
          <Shield size={26} />
        </div>
        <div>
          <h2 style={{ fontSize: '28px', color: '#ffffff' }}>Panel Administrativo</h2>
          <p style={{ fontSize: '13px', color: 'var(--text-secondary)' }}>
            Consola central de supervisión, auditoría y control de seguridad
          </p>
        </div>
      </div>

      {/* TABS SELECTOR */}
      <div style={{ display: 'flex', gap: '12px', marginBottom: '24px', borderBottom: '1px solid rgba(255,255,255,0.05)', paddingBottom: '16px' }}>
        <button
          onClick={() => setActiveTab('users')}
          className="btn-secondary"
          style={{
            background: activeTab === 'users' ? 'rgba(255,255,255,0.05)' : 'transparent',
            borderColor: activeTab === 'users' ? 'var(--primary)' : 'rgba(255,255,255,0.15)',
            gap: '8px',
            fontSize: '14px',
            padding: '10px 20px'
          }}
        >
          <Users size={16} />
          Usuarios Registrados
        </button>
        <button
          onClick={() => setActiveTab('logs')}
          className="btn-secondary"
          style={{
            background: activeTab === 'logs' ? 'rgba(255,255,255,0.05)' : 'transparent',
            borderColor: activeTab === 'logs' ? 'var(--primary)' : 'rgba(255,255,255,0.15)',
            gap: '8px',
            fontSize: '14px',
            padding: '10px 20px'
          }}
        >
          <Activity size={16} />
          Bitácora de Auditoría (Logs)
        </button>
      </div>

      {loading ? (
        <div style={{ display: 'flex', justifyContent: 'center', padding: '60px 0', color: 'var(--text-secondary)' }}>
          <span>Cargando datos...</span>
        </div>
      ) : (
        <>
          {activeTab === 'users' ? (
            // TAB USUARIOS
            <div className="glass-card" style={{ padding: '30px', overflowX: 'auto' }}>
              <table style={{ width: '100%', borderCollapse: 'collapse', textAlign: 'left', fontSize: '13px' }}>
                <thead>
                  <tr style={{ borderBottom: '1px solid rgba(255,255,255,0.05)', color: 'var(--text-secondary)' }}>
                    <th style={{ padding: '12px 16px' }}>USUARIO</th>
                    <th style={{ padding: '12px 16px' }}>CI</th>
                    <th style={{ padding: '12px 16px' }}>TELÉFONO</th>
                    <th style={{ padding: '12px 16px' }}>ROL</th>
                    <th style={{ padding: '12px 16px' }}>SALDO</th>
                    <th style={{ padding: '12px 16px' }}>ESTADO</th>
                    <th style={{ padding: '12px 16px', textAlign: 'center' }}>ACCIONES</th>
                  </tr>
                </thead>
                <tbody>
                  {users.map((item) => (
                    <tr key={item.uuid} style={{ borderBottom: '1px solid rgba(255,255,255,0.03)' }}>
                      <td style={{ padding: '16px' }}>
                        <div style={{ fontWeight: 600, color: '#ffffff' }}>{item.full_name}</div>
                        <div style={{ fontSize: '11px', color: 'var(--text-secondary)' }}>{item.email}</div>
                      </td>
                      <td style={{ padding: '16px', color: 'var(--text-primary)' }}>{item.ci}</td>
                      <td style={{ padding: '16px', color: 'var(--text-primary)' }}>{item.phone}</td>
                      <td style={{ padding: '16px' }}>
                        <span style={{
                          fontSize: '11px',
                          fontWeight: 700,
                          color: item.role === 'ADMIN' ? 'var(--text-warning)' : 'var(--text-secondary)'
                        }}>
                          {item.role}
                        </span>
                      </td>
                      <td style={{ padding: '16px', fontWeight: 700, color: '#ffffff' }}>
                        {item.wallet ? `${parseFloat(item.wallet.balance).toFixed(2)} Bs.` : 'N/A'}
                      </td>
                      <td style={{ padding: '16px' }}>
                        {item.is_active ? (
                          <span className="status-badge status-completed" style={{ fontSize: '10px' }}>Activo</span>
                        ) : (
                          <span className="status-badge status-failed" style={{ fontSize: '10px' }}>Bloqueado</span>
                        )}
                      </td>
                      <td style={{ padding: '16px', textAlign: 'center' }}>
                        <button
                          onClick={() => handleToggleBlock(item.uuid)}
                          disabled={actionLoading === item.uuid}
                          className="btn-secondary"
                          style={{
                            padding: '6px 12px',
                            fontSize: '12px',
                            gap: '6px',
                            borderRadius: '8px',
                            borderColor: item.is_active ? 'rgba(239, 68, 68, 0.3)' : 'rgba(16, 185, 129, 0.3)',
                            color: item.is_active ? 'var(--text-error)' : 'var(--text-success)',
                            width: '110px'
                          }}
                        >
                          {actionLoading === item.uuid ? 'Procesando...' : (
                            item.is_active ? (
                              <>
                                <Lock size={12} />
                                Bloquear
                              </>
                            ) : (
                              <>
                                <Unlock size={12} />
                                Desbloquear
                              </>
                            )
                          )}
                        </button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>

              {/* Paginación de Usuarios */}
              {usersTotalPages > 1 && (
                <div style={{ display: 'flex', justifyContent: 'center', alignItems: 'center', gap: '16px', marginTop: '24px' }}>
                  <button
                    disabled={usersPage === 1}
                    onClick={() => setUsersPage(p => p - 1)}
                    className="btn-secondary"
                    style={{ padding: '8px 12px', borderRadius: '8px' }}
                  >
                    <ChevronLeft size={16} />
                  </button>
                  <span style={{ fontSize: '13px', color: 'var(--text-secondary)' }}>
                    Página <strong>{usersPage}</strong> de {usersTotalPages}
                  </span>
                  <button
                    disabled={usersPage === usersTotalPages}
                    onClick={() => setUsersPage(p => p + 1)}
                    className="btn-secondary"
                    style={{ padding: '8px 12px', borderRadius: '8px' }}
                  >
                    <ChevronRight size={16} />
                  </button>
                </div>
              )}
            </div>
          ) : (
            // TAB LOGS DE AUDITORÍA
            <div className="glass-card" style={{ padding: '30px', overflowX: 'auto' }}>
              <table style={{ width: '100%', borderCollapse: 'collapse', textAlign: 'left', fontSize: '12px' }}>
                <thead>
                  <tr style={{ borderBottom: '1px solid rgba(255,255,255,0.05)', color: 'var(--text-secondary)' }}>
                    <th style={{ padding: '12px 16px' }}>FECHA</th>
                    <th style={{ padding: '12px 16px' }}>EVENTO</th>
                    <th style={{ padding: '12px 16px' }}>USUARIO RESPONSABLE</th>
                    <th style={{ padding: '12px 16px' }}>IP</th>
                    <th style={{ padding: '12px 16px' }}>USER AGENT</th>
                    <th style={{ padding: '12px 16px' }}>DETALLES CONTEXTO (METADATA)</th>
                  </tr>
                </thead>
                <tbody>
                  {logs.map((log, index) => (
                    <tr key={index} style={{ borderBottom: '1px solid rgba(255,255,255,0.03)' }}>
                      <td style={{ padding: '16px', color: 'var(--text-secondary)', whiteSpace: 'nowrap' }}>
                        {new Date(log.created_at).toLocaleString()}
                      </td>
                      <td style={{ padding: '16px', fontWeight: 700, color: 'var(--primary)' }}>
                        {log.event}
                      </td>
                      <td style={{ padding: '16px' }}>
                        {log.user ? (
                          <div>
                            <div style={{ color: '#ffffff', fontWeight: 600 }}>{log.user.full_name}</div>
                            <div style={{ fontSize: '10px', color: 'var(--text-secondary)' }}>{log.user.email}</div>
                          </div>
                        ) : (
                          <span style={{ color: 'var(--text-secondary)', fontStyle: 'italic' }}>Sistema/Invitado</span>
                        )}
                      </td>
                      <td style={{ padding: '16px', color: 'var(--text-primary)' }}>{log.ip_address}</td>
                      <td style={{ padding: '16px', color: 'var(--text-secondary)', maxWidth: '150px', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }} title={log.user_agent}>
                        {log.user_agent}
                      </td>
                      <td style={{ padding: '16px' }}>
                        {log.metadata ? (
                          <pre style={{
                            margin: 0,
                            fontFamily: 'monospace',
                            fontSize: '11px',
                            background: 'rgba(0,0,0,0.2)',
                            padding: '6px 10px',
                            borderRadius: '6px',
                            color: 'var(--text-secondary)',
                            maxWidth: '220px',
                            overflowX: 'auto'
                          }}>
                            {JSON.stringify(log.metadata, null, 2)}
                          </pre>
                        ) : (
                          <span style={{ color: 'var(--text-secondary)', fontStyle: 'italic' }}>Vacio</span>
                        )}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>

              {/* Paginación de Logs */}
              {logsTotalPages > 1 && (
                <div style={{ display: 'flex', justifyContent: 'center', alignItems: 'center', gap: '16px', marginTop: '24px' }}>
                  <button
                    disabled={logsPage === 1}
                    onClick={() => setLogsPage(p => p - 1)}
                    className="btn-secondary"
                    style={{ padding: '8px 12px', borderRadius: '8px' }}
                  >
                    <ChevronLeft size={16} />
                  </button>
                  <span style={{ fontSize: '13px', color: 'var(--text-secondary)' }}>
                    Página <strong>{logsPage}</strong> de {logsTotalPages}
                  </span>
                  <button
                    disabled={logsPage === logsTotalPages}
                    onClick={() => setLogsPage(p => p + 1)}
                    className="btn-secondary"
                    style={{ padding: '8px 12px', borderRadius: '8px' }}
                  >
                    <ChevronRight size={16} />
                  </button>
                </div>
              )}
            </div>
          )}
        </>
      )}

    </div>
  );
};

export default AdminPanel;
