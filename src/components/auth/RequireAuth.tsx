import React from 'react';
import { Navigate, useLocation } from 'react-router-dom';
import { readSession } from '../../services/session';
import { canAccessPath, ROLE_HOME } from '../../config/navigation';
import { useAuth } from '../../context/AuthContext';

/** Sends signed-out visitors to /login and brings them back afterwards. */
export const RequireAuth: React.FC<{ children: React.ReactNode }> = ({ children }) => {
  const { user } = useAuth();
  const location = useLocation();
  if (!user || !readSession()) {
    let explicitSignOut = false;
    try {
      explicitSignOut = sessionStorage.getItem('tarumt_signed_out') === '1';
    } catch {
      // Ignore storage access errors
    }
    return (
      <Navigate
        to="/login"
        replace
        state={explicitSignOut ? null : { from: location.pathname + location.search + location.hash }}
      />
    );
  }
  if (!canAccessPath(location.pathname, user.role)) {
    return <Navigate to={ROLE_HOME[user.role]} replace />;
  }
  return <>{children}</>;
};
