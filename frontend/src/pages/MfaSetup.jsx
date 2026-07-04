import React, { useState, useEffect } from 'react';
import { useAuth, api } from '../context/AuthContext';
import { useNavigate } from 'react-router-dom';
import { ShieldCheck, ShieldAlert, KeyRound, Copy, Check } from 'lucide-react';

const MfaSetup = () => {
  const { user, updateProfile } = useAuth();
  const navigate = useNavigate();

  const [qrCode, setQrCode] = useState('');
  const [totpCode, setTotpCode] = useState('');
  const [loading, setLoading] = useState(false);
  
  const [error, setError] = useState('');
  const [success, setSuccess] = useState('');

  const fetchQrCode = async () => {
    try {
      const { data } = await api.post('/auth/mfa/enable');
      setQrCode(data.qr_code);
    } catch (err) {
      setError(err.response?.data?.message || 'Error al generar código QR para MFA.');
    }
  };

  useEffect(() => {
    if (user?.totp_enabled) {
      navigate('/');
    } else {
      fetchQrCode();
    }
  }, [user]);

  const handleSubmit = async (e) => {
    e.preventDefault();
    setLoading(true);
    setError('');
    setSuccess('');
    try {
      await api.post('/auth/mfa/confirm', { totp_code: totpCode });
      setSuccess('¡Autenticación en dos pasos habilitada con éxito!');
      await updateProfile();
      setTimeout(() => {
        navigate('/');
      }, 1500);
    } catch (err) {
      setError(err.response?.data?.error || err.response?.data?.message || 'Código incorrecto. Revisa que el código sea idéntico al de la aplicación.');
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
        maxWidth: '460px',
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
          background: 'linear-gradient(90deg, transparent, var(--secondary), transparent)'
        }} />

        <form onSubmit={handleSubmit} style={{ display: 'flex', flexDirection: 'column', gap: '24px' }}>
          <div style={{ textAlign: 'center', marginBottom: '8px' }}>
            <h2 style={{ fontSize: '26px', color: '#ffffff', marginBottom: '8px' }}>Doble Factor de Seguridad</h2>
            <p style={{ fontSize: '13px', color: 'var(--text-secondary)' }}>
              Configura Google Authenticator en tu dispositivo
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

          {/* QR Code Container */}
          {qrCode ? (
            <div style={{
              display: 'flex',
              flexDirection: 'column',
              alignItems: 'center',
              background: 'rgba(255, 255, 255, 0.03)',
              border: '1px solid var(--border-color)',
              borderRadius: '12px',
              padding: '24px',
              gap: '16px'
            }}>
              <img 
                src={qrCode} 
                alt="MFA QR Code" 
                style={{ 
                  width: '180px', 
                  height: '180px', 
                  borderRadius: '8px',
                  border: '4px solid #ffffff'
                }} 
              />
              <span style={{ fontSize: '12px', color: 'var(--text-secondary)', textAlign: 'center', lineHeight: '1.4' }}>
                Escanea este código con tu aplicación de autenticación para vincular tu billetera
              </span>
            </div>
          ) : (
            <div style={{ textAlign: 'center', padding: '30px 0', color: 'var(--text-secondary)' }}>
              Generando código de configuración...
            </div>
          )}

          <div style={{ display: 'flex', flexDirection: 'column', gap: '6px' }}>
            <label style={{ fontSize: '12px', fontWeight: 600, color: 'var(--text-secondary)' }}>
              CÓDIGO GENERADO POR GOOGLE AUTHENTICATOR
            </label>
            <div style={{ position: 'relative' }}>
              <KeyRound size={16} style={{
                position: 'absolute',
                left: '12px',
                top: '50%',
                transform: 'translateY(-50%)',
                color: 'var(--text-secondary)'
              }} />
              <input
                type="text"
                required
                maxLength={6}
                placeholder="Ingresa el código de 6 dígitos"
                className="form-input"
                style={{ paddingLeft: '40px', letterSpacing: '4px', textAlign: 'center', fontWeight: 700 }}
                value={totpCode}
                onChange={(e) => setTotpCode(e.target.value.replace(/[^0-9]/g, ''))}
              />
            </div>
          </div>

          <button type="submit" className="btn-primary" disabled={loading || !qrCode} style={{ width: '100%' }}>
            {loading ? 'Activando...' : 'Confirmar y Habilitar'}
          </button>

          <button 
            type="button" 
            className="btn-secondary" 
            style={{ width: '100%' }}
            onClick={() => navigate('/')}
          >
            Cancelar
          </button>
        </form>
      </div>
    </div>
  );
};

export default MfaSetup;
