import React, { createContext, useContext } from 'react';
import type { UserRole, RoleProfile } from '../types';
import { ROLE_PROFILES } from '../data/mockData';
import { useAuth } from './AuthContext';

interface RoleContextType {
  currentRole: UserRole;
  activeProfile: RoleProfile;
}

const RoleContext = createContext<RoleContextType | undefined>(undefined);

export const RoleProvider: React.FC<{ children: React.ReactNode }> = ({ children }) => {
  const { user } = useAuth();
  const currentRole = user?.role ?? 'student';
  const profile = ROLE_PROFILES[currentRole];

  return (
    <RoleContext.Provider value={{
      currentRole,
      activeProfile: user ? { ...profile, name: user.name, avatar: user.avatar } : profile,
    }}>
      {children}
    </RoleContext.Provider>
  );
};

export const useRole = (): RoleContextType => {
  const context = useContext(RoleContext);
  if (!context) throw new Error('useRole must be used within a RoleProvider');
  return context;
};
