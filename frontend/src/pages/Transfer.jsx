import React, { useState, useEffect } from 'react';
import { api, useAuth } from '../context/AuthContext';
import { useNavigate } from 'react-router-dom';
import { ArrowUpRight, ShieldAlert, ShieldCheck, Timer, UserCheck, AlertTriangle } from 'lucide-react';

// Helper para generar UUID v4 compatible con navegadores antiguos y modernos
const generateUuid = () => {
  try {
    return window.crypto.randomUUID();
  } catch (e) {
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function(c) {
      const r = Math.random() * 16 | 0, v = c === 'x' ? r : (r & 0x3 | 0x8);
      return v.toString(16);
    });
  }
};

const Transfer = () => {
  const { updateProfile } = useAuth();
  const navigate = useNavigate();

  // Estados del Formulario (Paso 1)
  const [destinatario, setDestinatario] = useState('');
  const [monto, setMonto] = useState('');
  const [descripcion, setDescripcion] = useState('');
  
  // Estados de Transferencia Creada (Paso 2)
  const [transfer, setTransfer] = useState(null);
  const [totpCode, setTotpCode] = useState('');
  const [timeLeft, setTimeLeft] = useState(0); // Temporizador de confirmación
  
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');
  const [success, setSuccess] = useState('');

  // Efecto para el temporizador de cuenta regresiva (TTL 120s)
  useEffect(() => {
    if (!transfer || timeLeft <= 0) return;

    const timer = setInterval(() => {
      setTimeLeft((prev) => {
        if (prev <= 1) {
          clearInterval(timer);
          setError('La solicitud de transferencia ha expirado.');
          return 0;
        }
        return prev - 1;
      });
    }, 1000);

    return () => clearInterval(timer);
  }, [transfer, timeLeft]);

  // Paso 1: Iniciar transferencia
  const handleInitiate = async (e) => {
    e.preventDefault();
    setLoading(true);
    setError('');
    try {
      const idempotencyKey = generateUuid();
      
      const { data } = await api.post('/transfers', {
        destinatario,
        monto: parseFloat(monto),
        descripcion
      }, {
        headers: { 'Idempotency-Key': idempotencyKey } // RS-05: Evita dobles cobros
      });

      setTransfer(data.data);
      setTimeLeft(data.data.expires_in);
    } catch (err) {
      setError(err.response?.data?.error || err.response?.data?.message || 'Error al iniciar la transferencia.');
    } finally {
      setLoading(false);
    }
  };

  // Paso 2: Confirmar transferencia
  const handleConfirm = async (e) => {
    e.preventDefault();
    if (timeLeft <= 0) return;
    setLoading(true);
    setError('');
    setSuccess('');
    try {
      const { data } = await api.post(`/transfers/${transfer.uuid}/confirm`, {
        totp_code: transfer.requires_totp ? totpCode : null
      });
      setSuccess(data.message || 'Transferencia procesada con éxito.');
      await updateProfile(); // Recargar saldo
      setTimeout(() => {
        navigate('/');
      }, 1500);
    } catch (err) {
      setError(err.response?.data?.error || err.response?.data?.message || 'Error al confirmar la transferencia.');
    } finally {
      setLoading(false);
    }
  };

  // Paso 2: Cancelar transferencia
  const handleCancel = async () => {
    if (!transfer) return;
    setLoading(true);
    setError('');
    try {
      await api.post(`/transfers/${transfer.uuid}/cancel`);
      navigate('/');
    } catch (err) {
      setError(err.response?.data?.error || 'Error al cancelar la transferencia.');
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
        maxWidth: '480px',
        padding: '40px',
        position: 'relative'
      }}>
        {/* Glow decoration */}
        <div style={{
          position: 'absolute',
          top: 0,
          left: '50%',
          transform: 'translateX(-50%)',
          width: '50%',
          height: '2px',
          background: 'linear-gradient(90deg, transparent, var(--primary), transparent)'
        }} />

        {!transfer ? (
          // PASO 1: INICIAR TRANSFERENCIA
          <form onSubmit={handleInitiate} style={{ display: 'flex', flexDirection: 'column', gap: '24px' }}>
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
                <ArrowUpRight size={24} />
              </div>
              <h2 style={{ fontSize: '26px', color: '#ffffff', marginBottom: '8px' }}>Enviar Dinero</h2>
              <p style={{ fontSize: '13px', color: 'var(--text-secondary)' }}>
                Envía saldo de forma segura a cualquier usuario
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

            <div style={{ display: 'flex', flexDirection: 'column', gap: '16px' }}>
              <div style={{ display: 'flex', flexDirection: 'column', gap: '6px' }}>
                <label style={{ fontSize: '12px', fontWeight: 600, color: 'var(--text-secondary)' }}>
                  CORREO O TELÉFONO DEL DESTINATARIO
                </label>
                <input
                  type="text"
                  required
                  placeholder="ejemplo@securewallet.com o 70000003"
                  className="form-input"
                  value={destinatario}
                  onChange={(e) => setDestinatario(e.target.value)}
                />
              </div>

              <div style={{ display: 'flex', flexDirection: 'column', gap: '6px' }}>
                <label style={{ fontSize: '12px', fontWeight: 600, color: 'var(--text-secondary)' }}>
                  MONTO A ENVIAR (BS.)
                </label>
                <input
                  type="number"
                  step="0.01"
                  required
                  placeholder="0.00"
                  className="form-input"
                  style={{ fontSize: '20px', fontWeight: 700 }}
                  value={monto}
                  onChange={(e) => setMonto(e.target.value)}
                />
                <span style={{ fontSize: '11px', color: 'var(--text-secondary)' }}>
                  Límites: Mínimo 1.00 Bs. — Máximo 5,000.00 Bs.
                </span>
              </div>

              <div style={{ display: 'flex', flexDirection: 'column', gap: '6px' }}>
                <label style={{ fontSize: '12px', fontWeight: 600, color: 'var(--text-secondary)' }}>
                  DESCRIPCIÓN (OPCIONAL)
                </label>
                <textarea
                  placeholder="Ej. Pago de almuerzo"
                  className="form-input"
                  style={{ height: '80px', resize: 'none' }}
                  value={descripcion}
                  onChange={(e) => setDescripcion(e.target.value)}
                />
              </div>
            </div>

            <button type="submit" className="btn-primary" disabled={loading} style={{ width: '100%' }}>
              {loading ? 'Iniciando transferencia...' : 'Siguiente'}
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
        ) : (
          // PASO 2: MOSTRAR DESTINATARIO Y CONFIRMAR EXPLÍCITAMENTE (RF-07)
          <form onSubmit={handleConfirm} style={{ display: 'flex', flexDirection: 'column', gap: '24px' }}>
            <div style={{ textAlign: 'center', marginBottom: '8px' }}>
              <div style={{
                background: 'rgba(245, 158, 11, 0.1)',
                width: '48px',
                height: '48px',
                borderRadius: '50%',
                display: 'inline-flex',
                alignItems: 'center',
                justifyContent: 'center',
                color: 'var(--text-warning)',
                marginBottom: '16px'
              }}>
                <UserCheck size={24} />
              </div>
              <h2 style={{ fontSize: '26px', color: '#ffffff', marginBottom: '8px' }}>Confirmación</h2>
              <p style={{ fontSize: '13px', color: 'var(--text-secondary)' }}>
                Revisa los datos del destinatario antes de confirmar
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

            {/* Ficha Resumen Destinatario */}
            <div style={{
              background: 'rgba(255, 255, 255, 0.02)',
              border: '1px solid var(--border-color)',
              borderRadius: '12px',
              padding: '20px',
              display: 'flex',
              flexDirection: 'column',
              gap: '12px'
            }}>
              <div style={{ display: 'flex', justifyContent: 'space-between', borderBottom: '1px solid rgba(255,255,255,0.03)', paddingBottom: '8px' }}>
                <span style={{ fontSize: '13px', color: 'var(--text-secondary)' }}>Destinatario:</span>
                <span style={{ fontSize: '13px', fontWeight: 700, color: '#ffffff' }}>{transfer.receiver.full_name}</span>
              </div>
              <div style={{ display: 'flex', justifyContent: 'space-between', borderBottom: '1px solid rgba(255,255,255,0.03)', paddingBottom: '8px' }}>
                <span style={{ fontSize: '13px', color: 'var(--text-secondary)' }}>Correo:</span>
                <span style={{ fontSize: '13px', color: 'var(--text-primary)' }}>{transfer.receiver.email}</span>
              </div>
              <div style={{ display: 'flex', justifyContent: 'space-between', borderBottom: '1px solid rgba(255,255,255,0.03)', paddingBottom: '8px' }}>
                <span style={{ fontSize: '13px', color: 'var(--text-secondary)' }}>Monto a enviar:</span>
                <span style={{ fontSize: '15px', fontWeight: 800, color: 'var(--primary)' }}>{parseFloat(transfer.amount).toFixed(2)} Bs.</span>
              </div>
              <div style={{ display: 'flex', justifyContent: 'space-between' }}>
                <span style={{ fontSize: '13px', color: 'var(--text-secondary)' }}>Detalle:</span>
                <span style={{ fontSize: '13px', color: 'var(--text-primary)', fontStyle: 'italic' }}>{transfer.description || 'Sin descripción'}</span>
              </div>
            </div>

            {/* Temporizador */}
            {timeLeft > 0 ? (
              <div style={{
                display: 'flex',
                alignItems: 'center',
                justifyContent: 'center',
                gap: '8px',
                color: 'var(--text-warning)',
                fontSize: '13px'
              }}>
                <Timer size={14} />
                <span>Tiempo restante para confirmar: <strong>{timeLeft}s</strong></span>
              </div>
            ) : (
              <div style={{
                display: 'flex',
                alignItems: 'center',
                justifyContent: 'center',
                gap: '8px',
                color: 'var(--text-error)',
                fontSize: '13px'
              }}>
                <AlertTriangle size={14} />
                <span>Esta solicitud ha expirado.</span>
              </div>
            )}

            {/* Requerimiento TOTP (>500 Bs) */}
            {transfer.requires_totp && timeLeft > 0 && (
              <div style={{ display: 'flex', flexDirection: 'column', gap: '6px' }}>
                <label style={{ fontSize: '12px', fontWeight: 600, color: 'var(--text-warning)' }}>
                  TRANSFERENCIA MAYOR A 500 BS: REQUIERE CÓDIGO TOTP
                </label>
                <input
                  type="text"
                  required
                  maxLength={6}
                  placeholder="000 000"
                  className="form-input"
                  style={{ textAlign: 'center', letterSpacing: '4px', border: '1px solid rgba(245, 158, 11, 0.4)' }}
                  value={totpCode}
                  onChange={(e) => setTotpCode(e.target.value.replace(/[^0-9]/g, ''))}
                />
              </div>
            )}

            <button 
              type="submit" 
              className="btn-primary" 
              disabled={loading || timeLeft <= 0} 
              style={{ width: '100%', padding: '14px' }}
            >
              {loading ? 'Confirmando...' : 'Confirmar Transferencia'}
            </button>

            <button 
              type="button" 
              className="btn-secondary" 
              style={{ width: '100%', borderColor: 'rgba(239, 68, 68, 0.2)', color: 'var(--text-error)' }}
              onClick={handleCancel}
              disabled={loading}
            >
              Cancelar
            </button>
          </form>
        )}
      </div>
    </div>
  );
};

export default Transfer;
