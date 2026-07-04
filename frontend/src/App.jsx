import React from 'react';
import { BrowserRouter as Router, Routes, Route, Navigate } from 'react-router-dom';
import { AuthProvider, useAuth } from './context/AuthContext';
import Navbar from './components/Navbar';

// Páginas del sistema
import Login from './pages/Login';
import Register from './pages/Register';
import Dashboard from './pages/Dashboard';
import MfaSetup from './pages/MfaSetup';
import Topup from './pages/Topup';
import Transfer from './pages/Transfer';
import AdminPanel from './pages/AdminPanel';

// Componente para proteger rutas privadas
const ProtectedRoute = ({ children, allowedRole = null }) => {
  const { user, loading } = useAuth();

  if (loading) {
    return (
      <div style={{ display: 'flex', justifyContent: 'center', alignItems: 'center', height: '100vh' }}>
        <span style={{ fontSize: '16px', color: 'var(--text-secondary)' }}>Cargando Sesión...</span>
      </div>
    );
  }

  // Redirigir a Login si no está autenticado
  if (!user) {
    return <Navigate to="/login" replace />;
  }

  // Redirigir a Dashboard si el rol no está permitido
  if (allowedRole && user.role !== allowedRole) {
    return <Navigate to="/" replace />;
  }

  return (
    <>
      <Navbar />
      {children}
    </>
  );
};

// Componente para proteger rutas de login/registro (solo accesibles si no ha iniciado sesión)
const PublicOnlyRoute = ({ children }) => {
  const { user, loading } = useAuth();

  if (loading) {
    return (
      <div style={{ display: 'flex', justifyContent: 'center', alignItems: 'center', height: '100vh' }}>
        <span style={{ fontSize: '16px', color: 'var(--text-secondary)' }}>Cargando...</span>
      </div>
    );
  }

  if (user) {
    return <Navigate to="/" replace />;
  }

  return children;
};

const App = () => {
  return (
    <AuthProvider>
      <Router>
        <Routes>
          {/* Rutas Públicas */}
          <Route path="/login" element={
            <PublicOnlyRoute>
              <Login />
            </PublicOnlyRoute>
          } />
          
          <Route path="/register" element={
            <PublicOnlyRoute>
              <Register />
            </PublicOnlyRoute>
          } />

          {/* Rutas Protegidas (Usuarios / Clientes) */}
          <Route path="/" element={
            <ProtectedRoute>
              <Dashboard />
            </ProtectedRoute>
          } />

          <Route path="/mfa-setup" element={
            <ProtectedRoute>
              <MfaSetup />
            </ProtectedRoute>
          } />

          <Route path="/topup" element={
            <ProtectedRoute>
              <Topup />
            </ProtectedRoute>
          } />

          <Route path="/transfer" element={
            <ProtectedRoute>
              <Transfer />
            </ProtectedRoute>
          } />

          {/* Rutas de Administración (ADMIN) */}
          <Route path="/admin" element={
            <ProtectedRoute allowedRole="ADMIN">
              <AdminPanel />
            </ProtectedRoute>
          } />

          {/* Redirección por defecto */}
          <Route path="*" element={<Navigate to="/" replace />} />
        </Routes>
      </Router>
    </AuthProvider>
  );
};

export default App;
