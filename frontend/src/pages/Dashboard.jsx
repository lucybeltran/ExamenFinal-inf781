import React, { useState, useEffect } from 'react';
import { useAuth, api } from '../context/AuthContext';
import { Link } from 'react-router-dom';
import { Wallet, ShieldCheck, ShieldAlert, ArrowUpRight, ArrowDownLeft, Landmark, RefreshCw, ChevronLeft, ChevronRight } from 'lucide-react';

const Dashboard = () => {
  const { user, updateProfile } = useAuth();
  const [balance, setBalance] = useState(0.00);
  const [transactions, setTransactions] = useState([]);
  const [loading, setLoading] = useState(true);
  
  // Paginación del historial (RF-08)
  const [page, setPage] = useState(1);
  const [totalPages, setTotalPages] = useState(1);
  const [refreshing, setRefreshing] = useState(false);

  const fetchWalletDetails = async () => {
    try {
      const walletRes = await api.get('/wallet');
      setBalance(walletRes.data.data.balance);
    } catch (e) {
      console.error('Error loading wallet balance', e);
    }
  };

  const fetchHistory = async () => {
    try {
      const historyRes = await api.get(`/transactions?page=${page}`);
      setTransactions(historyRes.data.data);
      // Laravel pagination variables
      setTotalPages(historyRes.data.meta?.last_page || 1);
    } catch (e) {
      console.error('Error loading history', e);
    }
  };

  const reloadDashboard = async () => {
    setRefreshing(true);
    await Promise.all([updateProfile(), fetchWalletDetails(), fetchHistory()]);
    setRefreshing(false);
  };

  useEffect(() => {
    setLoading(true);
    Promise.all([fetchWalletDetails(), fetchHistory()]).finally(() => setLoading(false));
  }, [page]);

  if (loading && page === 1) {
    return (
      <div style={{ display: 'flex', justifyContent: 'center', alignItems: 'center', height: '80vh' }}>
        <span style={{ fontSize: '18px', color: 'var(--text-secondary)' }}>Cargando Panel...</span>
      </div>
    );
  }

  return (
    <div className="dashboard-container animate-fade-in" style={{ display: 'flex', flexDirection: 'column', gap: '32px' }}>
      
      {/* SECCIÓN SUPERIOR: SALDO + MFA + ACCIONES */}
      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(320px, 1fr))', gap: '24px' }}>
        
        {/* CARD DE BILLETERA (SALDO BS.) */}
        <div className="glass-card" style={{
          padding: '30px',
          display: 'flex',
          flexDirection: 'column',
          justifyContent: 'space-between',
          minHeight: '200px',
          position: 'relative',
          overflow: 'hidden'
        }}>
          {/* Decorative background circle */}
          <div style={{
            position: 'absolute',
            right: '-30px',
            bottom: '-30px',
            width: '120px',
            height: '120px',
            borderRadius: '50%',
            background: 'rgba(16, 185, 129, 0.03)',
            border: '1px solid rgba(16, 185, 129, 0.05)'
          }} />

          <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start' }}>
            <div>
              <span style={{ fontSize: '13px', fontWeight: 600, color: 'var(--text-secondary)', letterSpacing: '0.05em' }}>
                SALDO DISPONIBLE
              </span>
              <h1 style={{ fontSize: '42px', fontWeight: 700, color: '#ffffff', marginTop: '6px', fontFamily: 'var(--font-display)' }}>
                {parseFloat(balance).toFixed(2)} <span style={{ fontSize: '20px', fontWeight: 500, color: 'var(--primary)' }}>Bs.</span>
              </h1>
            </div>
            <div style={{
              background: 'rgba(16, 185, 129, 0.1)',
              padding: '10px',
              borderRadius: '10px',
              color: 'var(--primary)'
            }}>
              <Wallet size={24} />
            </div>
          </div>

          <div style={{ display: 'flex', gap: '12px', marginTop: '24px' }}>
            <Link to="/topup" className="btn-primary" style={{ flex: 1, textDecoration: 'none', fontSize: '14px' }}>
              <Landmark size={16} />
              Recargar Saldo
            </Link>
            <Link to="/transfer" className="btn-secondary" style={{ flex: 1, textDecoration: 'none', fontSize: '14px' }}>
              <ArrowUpRight size={16} />
              Enviar Dinero
            </Link>
          </div>
        </div>

        {/* CARD DE SEGURIDAD (MFA / GOOGLE AUTHENTICATOR) */}
        <div className="glass-card" style={{
          padding: '30px',
          display: 'flex',
          flexDirection: 'column',
          justifyContent: 'space-between',
          minHeight: '200px'
        }}>
          <div>
            <span style={{ fontSize: '13px', fontWeight: 600, color: 'var(--text-secondary)', letterSpacing: '0.05em' }}>
              SEGURIDAD DE LA CUENTA
            </span>
            <div style={{ display: 'flex', alignItems: 'center', gap: '10px', marginTop: '16px' }}>
              {user.totp_enabled ? (
                <>
                  <div className="status-badge status-completed">
                    <ShieldCheck size={14} />
                    MFA Habilitado
                  </div>
                  <span style={{ fontSize: '13px', color: 'var(--text-secondary)' }}>Google Authenticator Activo</span>
                </>
              ) : (
                <>
                  <div className="status-badge status-failed">
                    <ShieldAlert size={14} />
                    MFA Vulnerable
                  </div>
                  <span style={{ fontSize: '13px', color: 'var(--text-secondary)' }}>Verificación en dos pasos inactiva</span>
                </>
              )}
            </div>
            <p style={{ fontSize: '12px', color: 'var(--text-secondary)', marginTop: '12px', lineHeight: '1.5' }}>
              La autenticación multifactor protege tu cuenta de accesos no autorizados exigiendo un código temporal al iniciar sesión y en transferencias de alto valor.
            </p>
          </div>

          {!user.totp_enabled && (
            <Link to="/mfa-setup" className="btn-primary" style={{
              background: 'linear-gradient(135deg, var(--secondary) 0%, #1e40af 100%)',
              boxShadow: '0 4px 12px rgba(59, 130, 246, 0.2)',
              marginTop: '16px',
              textDecoration: 'none',
              fontSize: '14px'
            }}>
              Configurar Google Authenticator
            </Link>
          )}
        </div>

      </div>

      {/* HISTORIAL DE MOVIMIENTOS (RF-08) */}
      <div className="glass-card" style={{ padding: '30px' }}>
        <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: '24px' }}>
          <div>
            <h3 style={{ fontSize: '20px', color: '#ffffff' }}>Historial de Movimientos</h3>
            <p style={{ fontSize: '12px', color: 'var(--text-secondary)' }}>Historial de recargas, envíos y recepciones</p>
          </div>
          <button 
            onClick={reloadDashboard}
            disabled={refreshing}
            className="btn-secondary" 
            style={{ padding: '8px 12px', fontSize: '12px', gap: '6px', borderRadius: '8px' }}
          >
            <RefreshCw size={12} className={refreshing ? 'animate-spin' : ''} />
            {refreshing ? 'Actualizando...' : 'Actualizar'}
          </button>
        </div>

        {transactions.length === 0 ? (
          <div style={{ textAlign: 'center', padding: '40px 0', color: 'var(--text-secondary)' }}>
            <p style={{ fontSize: '14px' }}>No se registraron movimientos en esta cuenta.</p>
          </div>
        ) : (
          <div style={{ overflowX: 'auto' }}>
            <table style={{ width: '100%', borderCollapse: 'collapse', textAlign: 'left', fontSize: '14px' }}>
              <thead>
                <tr style={{ borderBottom: '1px solid rgba(255,255,255,0.05)', color: 'var(--text-secondary)' }}>
                  <th style={{ padding: '12px 16px', fontWeight: 500 }}>FECHA</th>
                  <th style={{ padding: '12px 16px', fontWeight: 500 }}>TIPO</th>
                  <th style={{ padding: '12px 16px', fontWeight: 500 }}>DESCRIPCIÓN</th>
                  <th style={{ padding: '12px 16px', fontWeight: 500 }}>CONTRAPARTE</th>
                  <th style={{ padding: '12px 16px', fontWeight: 500, textAlign: 'right' }}>MONTO</th>
                  <th style={{ padding: '12px 16px', fontWeight: 500, textAlign: 'right' }}>BALANCE RESULTANTE</th>
                </tr>
              </thead>
              <tbody>
                {transactions.map((tx) => (
                  <tr key={tx.uuid} style={{ borderBottom: '1px solid rgba(255,255,255,0.03)' }}>
                    <td style={{ padding: '16px', color: 'var(--text-secondary)' }}>
                      {new Date(tx.created_at).toLocaleString()}
                    </td>
                    <td style={{ padding: '16px' }}>
                      {tx.type === 'TOPUP' && (
                        <div className="status-badge status-completed" style={{ fontSize: '10px' }}>
                          <Landmark size={10} />
                          Recarga
                        </div>
                      )}
                      {tx.type === 'TRANSFER_SENT' && (
                        <div className="status-badge status-failed" style={{ fontSize: '10px' }}>
                          <ArrowUpRight size={10} />
                          Envío
                        </div>
                      )}
                      {tx.type === 'TRANSFER_RECEIVED' && (
                        <div className="status-badge status-completed" style={{ fontSize: '10px' }}>
                          <ArrowDownLeft size={10} />
                          Recepción
                        </div>
                      )}
                    </td>
                    <td style={{ padding: '16px', color: '#ffffff', fontWeight: 500 }}>
                      {tx.description || 'Sin descripción'}
                    </td>
                    <td style={{ padding: '16px', color: 'var(--text-secondary)' }}>
                      {tx.counterpart ? (
                        <div>
                          <div style={{ fontWeight: 600, color: 'var(--text-primary)' }}>{tx.counterpart.full_name}</div>
                          <div style={{ fontSize: '11px' }}>{tx.counterpart.email}</div>
                        </div>
                      ) : (
                        <span style={{ fontStyle: 'italic' }}>N/A</span>
                      )}
                    </td>
                    <td style={{ 
                      padding: '16px', 
                      textAlign: 'right', 
                      fontWeight: 700, 
                      color: tx.type === 'TRANSFER_SENT' ? 'var(--text-error)' : 'var(--text-success)'
                    }}>
                      {tx.type === 'TRANSFER_SENT' ? '-' : '+'}{parseFloat(tx.amount).toFixed(2)} Bs.
                    </td>
                    <td style={{ padding: '16px', textAlign: 'right', color: 'var(--text-secondary)', fontWeight: 600 }}>
                      {parseFloat(tx.balance_after).toFixed(2)} Bs.
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>

            {/* Paginación */}
            {totalPages > 1 && (
              <div style={{ display: 'flex', justifyContent: 'center', alignItems: 'center', gap: '16px', marginTop: '24px' }}>
                <button
                  disabled={page === 1}
                  onClick={() => setPage(p => p - 1)}
                  className="btn-secondary"
                  style={{ padding: '8px 12px', borderRadius: '8px' }}
                >
                  <ChevronLeft size={16} />
                </button>
                <span style={{ fontSize: '13px', color: 'var(--text-secondary)' }}>
                  Página <strong>{page}</strong> de {totalPages}
                </span>
                <button
                  disabled={page === totalPages}
                  onClick={() => setPage(p => p + 1)}
                  className="btn-secondary"
                  style={{ padding: '8px 12px', borderRadius: '8px' }}
                >
                  <ChevronRight size={16} />
                </button>
              </div>
            )}
          </div>
        )}
      </div>

    </div>
  );
};

export default Dashboard;
