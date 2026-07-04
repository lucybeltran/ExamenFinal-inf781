import React, { useState } from 'react';
import { api, useAuth } from '../context/AuthContext';
import { useNavigate } from 'react-router-dom';
import { Landmark, ShieldAlert, ShieldCheck } from 'lucide-react';

const Topup = () => {
  const { updateProfile } = useAuth();
  const navigate = useNavigate();
  const [amount, setAmount] = useState('');
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');
  const [success, setSuccess] = useState('');

  const handleSubmit = async (e) => {
    e.preventDefault();
    setLoading(true);
    setError('');
    setSuccess('');
    try {
      const { data } = await api.post('/wallet/topup', { amount: parseFloat(amount) });
      setSuccess(data.message || 'Recarga de saldo completada con éxito.');
      await updateProfile(); // Refresh balance context
      setTimeout(() => {
        navigate('/');
      }, 1500);
    } catch (err) {
      setError(err.response?.data?.error || err.response?.data?.message || 'Error al procesar la recarga.');
    } finally {
      setLoading(false);
    }
  };

  return (
    <div style={{
      minHeight: '85vh',
      display: 'flex',
      alignItems: 'center',
      justifyContent: 'center',
      padding: '20px'
    }}>
      <div className="glass-card animate-fade-in" style={{
        width: '100%',
        maxWidth: '420px',
        padding: '40px',
        position: 'relative'
      }}>
        {/* Border glow decoration */}
        <div style={{
          position: 'absolute',
          top: 0,
          left: '50%',
          transform: 'translateX(-50%)',
          width: '50%',
          height: '2px',
          background: 'linear-gradient(90deg, transparent, var(--primary), transparent)'
        }} />

        <form onSubmit={handleSubmit} style={{ display: 'flex', flexDirection: 'column', gap: '24px' }}>
          <div style={{ textAlign: 'center', marginBottom: '8px' }}>
            <div style={{
              background: 'rgba(16, 185, 129, 0.1)',
              width: '48px',
              height: '48px',
              borderRadius: '50%',
              display: 'inline-flex',
              alignItems: 'center',
              justifyContent: 'center',
              color: 'var(--primary)',
              marginBottom: '16px'
            }}>
              <Landmark size={24} />
            </div>
            <h2 style={{ fontSize: '26px', color: '#ffffff', marginBottom: '8px' }}>Recargar Saldo</h2>
            <p style={{ fontSize: '13px', color: 'var(--text-secondary)' }}>
              Carga fondos de simulación a tu billetera electrónica
            </p>
          </div>

          {error && (
            <div style={{
              background: 'rgba(239, 68, 68, 0.1)',
              border: '1px solid rgba(239, 68, 68, 0.2)',
              borderRadius: '8px',
              padding: '12px 16px',
              color: 'var(--text-error)',
              fontSize: '13px',
              display: 'flex',
              alignItems: 'center',
              gap: '8px'
            }}>
              <ShieldAlert size={16} />
              <span>{error}</span>
            </div>
          )}

          {success && (
            <div style={{
              background: 'rgba(16, 185, 129, 0.1)',
              border: '1px solid rgba(16, 185, 129, 0.2)',
              borderRadius: '8px',
              padding: '12px 16px',
              color: 'var(--text-success)',
              fontSize: '13px',
              display: 'flex',
              alignItems: 'center',
              gap: '8px'
            }}>
              <ShieldCheck size={16} />
              <span>{success}</span>
            </div>
          )}

          <div style={{ display: 'flex', flexDirection: 'column', gap: '6px' }}>
            <label style={{ fontSize: '12px', fontWeight: 600, color: 'var(--text-secondary)' }}>
              MONTO A RECARGAR (BS.)
            </label>
            <div style={{ position: 'relative' }}>
              <input
                type="number"
                step="0.01"
                required
                min="0.01"
                max="10000"
                placeholder="0.00"
                className="form-input"
                style={{ fontSize: '24px', fontWeight: 700, textAlign: 'center', padding: '16px 20px' }}
                value={amount}
                onChange={(e) => setAmount(e.target.value)}
              />
            </div>
            <span style={{ fontSize: '11px', color: 'var(--text-secondary)', textAlign: 'center', marginTop: '4px' }}>
              Monto máximo permitido: 10,000.00 Bs.
            </span>
          </div>

          <button type="submit" className="btn-primary" disabled={loading} style={{ width: '100%', padding: '14px' }}>
            {loading ? 'Procesando recarga...' : 'Confirmar Recarga'}
          </button>

          <button 
            type="button" 
            className="btn-secondary" 
            style={{ width: '100%' }}
            onClick={() => navigate('/')}
          >
            Volver
          </button>
        </form>
      </div>
    </div>
  );
};

export default Topup;
