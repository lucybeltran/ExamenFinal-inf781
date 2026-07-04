import React, { createContext, useContext, useState, useEffect } from 'react';
import axios from 'axios';

const AuthContext = createContext(null);

// Configuración global de Axios
export const api = axios.create({
  baseURL: 'http://localhost:8000/api/v1',
  withCredentials: true, // Envía cookies HttpOnly en las peticiones cruzadas
});

export const AuthProvider = ({ children }) => {
  const [user, setUser] = useState(null);
  const [accessToken, setAccessToken] = useState(null);
  const [mfaTicket, setMfaTicket] = useState(null);
  const [loading, setLoading] = useState(true);

  // Inyectar el token en las cabeceras de cada petición
  useEffect(() => {
    const requestInterceptor = api.interceptors.request.use((config) => {
      if (accessToken) {
        config.headers.Authorization = `Bearer ${accessToken}`;
      }
      return config;
    });

    return () => {
      api.interceptors.request.eject(requestInterceptor);
    };
  }, [accessToken]);

  // Manejo automático de renovación de sesión (Token Rotation RS-07)
  useEffect(() => {
    const responseInterceptor = api.interceptors.response.use(
      (response) => response,
      async (error) => {
        const originalRequest = error.config;

        // Si falla con 401 y no es un reintento
        if (error.response?.status === 401 && !originalRequest._retry) {
          // Evitar bucles infinitos en rutas de autenticación
          if (
            originalRequest.url.includes('/auth/login') ||
            originalRequest.url.includes('/auth/refresh') ||
            originalRequest.url.includes('/auth/mfa/verify')
          ) {
            return Promise.reject(error);
          }

          originalRequest._retry = true;

          try {
            // Intentar rotar el token llamando a /auth/refresh (envía cookie HttpOnly)
            const { data } = await api.post('/auth/refresh');
            const newAccessToken = data.access_token;

            setAccessToken(newAccessToken);
            originalRequest.headers.Authorization = `Bearer ${newAccessToken}`;

            // Re-ejecutar la petición original
            return api(originalRequest);
          } catch (refreshError) {
            // Si la rotación falla, el refresh token expiró o fue reutilizado (alerta de seguridad)
            logoutLocal();
            return Promise.reject(refreshError);
          }
        }

        return Promise.reject(error);
      }
    );

    return () => {
      api.interceptors.response.eject(responseInterceptor);
    };
  }, []);

  // Intentar cargar la sesión al iniciar la aplicación
  useEffect(() => {
    const checkSession = async () => {
      try {
        // Rotar el token al inicio para ver si hay una sesión activa
        const { data } = await api.post('/auth/refresh');
        setAccessToken(data.access_token);
        
        // Obtener el perfil
        const profileRes = await api.get('/me', {
          headers: { Authorization: `Bearer ${data.access_token}` }
        });
        setUser(profileRes.data.data);
      } catch (e) {
        // No hay sesión activa, continuar en modo público
      } finally {
        setLoading(false);
      }
    };
    checkSession();
  }, []);

  const logoutLocal = () => {
    setUser(null);
    setAccessToken(null);
    setMfaTicket(null);
  };

  const login = async (email, password) => {
    logoutLocal();
    const { data } = await api.post('/auth/login', { email, password });
    
    if (data.mfa_required) {
      setMfaTicket(data.mfa_ticket);
      return { mfaRequired: true };
    }

    setAccessToken(data.access_token);
    setUser(data.data);
    return { mfaRequired: false };
  };

  const verifyMfa = async (totpCode) => {
    if (!mfaTicket) throw new Error('Ticket MFA no encontrado.');
    
    const { data } = await api.post('/auth/mfa/verify', {
      mfa_ticket: mfaTicket,
      totp_code: totpCode
    });

    setMfaTicket(null);
    setAccessToken(data.access_token);
    setUser(data.data);
  };

  const register = async (formData) => {
    logoutLocal();
    const { data } = await api.post('/auth/register', formData);
    setAccessToken(data.access_token);
    setUser(data.data);
  };

  const logout = async () => {
    try {
      await api.post('/auth/logout');
    } catch (e) {
      // Ignorar fallos de red al cerrar sesión
    } finally {
      logoutLocal();
    }
  };

  const updateProfile = async () => {
    try {
      const { data } = await api.get('/me');
      setUser(data.data);
    } catch (e) {
      // Perfil no cargable
    }
  };

  return (
    <AuthContext.Provider
      value={{
        user,
        accessToken,
        mfaTicket,
        loading,
        login,
        verifyMfa,
        register,
        logout,
        updateProfile,
      }}
    >
      {children}
    </AuthContext.Provider>
  );
};

export const useAuth = () => useContext(AuthContext);
