/**
 * TAR UMT Attendance - PWA Service
 * Manages service worker registration, lifecycle updates, PWA install prompt, and push notification readiness.
 */

export interface BeforeInstallPromptEvent extends Event {
  readonly platforms: string[];
  readonly userChoice: Promise<{
    outcome: 'accepted' | 'dismissed';
    platform: string;
  }>;
  prompt(): Promise<void>;
}

type InstallPromptListener = (canInstall: boolean) => void;
type NetworkListener = (isOnline: boolean) => void;

class PwaService {
  private deferredPrompt: BeforeInstallPromptEvent | null = null;
  private installListeners = new Set<InstallPromptListener>();
  private networkListeners = new Set<NetworkListener>();
  private swRegistration: ServiceWorkerRegistration | null = null;

  constructor() {
    this.initListeners();
  }

  private initListeners(): void {
    if (typeof window === 'undefined') return;

    // Listen for browser PWA install prompt
    window.addEventListener('beforeinstallprompt', (event) => {
      event.preventDefault();
      this.deferredPrompt = event as BeforeInstallPromptEvent;
      this.notifyInstallListeners(true);
    });

    // App installed event
    window.addEventListener('appinstalled', () => {
      this.deferredPrompt = null;
      this.notifyInstallListeners(false);
    });

    // Online/Offline detection
    window.addEventListener('online', () => this.notifyNetworkListeners(true));
    window.addEventListener('offline', () => this.notifyNetworkListeners(false));
  }

  /**
   * Register the Progressive Web App service worker in production,
   * and purge any stale service worker / cache in Vite development mode.
   */
  public async register(): Promise<ServiceWorkerRegistration | null> {
    if (typeof window === 'undefined' || !('serviceWorker' in navigator)) {
      return null;
    }

    if (import.meta.env.DEV) {
      try {
        const registrations = await navigator.serviceWorker.getRegistrations();
        await Promise.all(registrations.map((reg) => reg.unregister()));
        if ('caches' in window) {
          const keys = await caches.keys();
          await Promise.all(keys.map((key) => caches.delete(key)));
        }
      } catch (error) {
        console.warn('[PWA] Failed to clear development service worker:', error);
      }
      return null;
    }

    try {
      const registration = await navigator.serviceWorker.register('/sw.js', {
        scope: '/',
      });
      this.swRegistration = registration;

      // Check for updates periodically (every 60 minutes)
      setInterval(() => {
        registration.update().catch(() => undefined);
      }, 60 * 60 * 1000);

      // Handle worker update found
      registration.addEventListener('updatefound', () => {
        const newWorker = registration.installing;
        if (!newWorker) return;

        newWorker.addEventListener('statechange', () => {
          if (newWorker.state === 'installed' && navigator.serviceWorker.controller) {
            // New version available
            window.dispatchEvent(new CustomEvent('pwa-update-available'));
          }
        });
      });

      return registration;
    } catch (error) {
      console.warn('[PWA] Service Worker registration failed:', error);
      return null;
    }
  }

  /**
   * Check if the PWA can be installed via the deferred prompt.
   */
  public canInstall(): boolean {
    return this.deferredPrompt !== null;
  }

  /**
   * Trigger the native browser PWA installation prompt.
   */
  public async promptInstall(): Promise<boolean> {
    if (!this.deferredPrompt) {
      return false;
    }

    try {
      await this.deferredPrompt.prompt();
      const choice = await this.deferredPrompt.userChoice;
      const accepted = choice.outcome === 'accepted';
      this.deferredPrompt = null;
      this.notifyInstallListeners(false);
      return accepted;
    } catch (err) {
      console.warn('[PWA] Error prompting installation:', err);
      return false;
    }
  }

  /**
   * Subscribe to installability changes (e.g. to show an "Install App" button).
   */
  public onInstallPromptChange(listener: InstallPromptListener): () => void {
    this.installListeners.add(listener);
    listener(this.canInstall());
    return () => this.installListeners.delete(listener);
  }

  private notifyInstallListeners(canInstall: boolean): void {
    this.installListeners.forEach((listener) => {
      try {
        listener(canInstall);
      } catch (e) {
        console.error(e);
      }
    });
  }

  /**
   * Check whether running in standalone PWA display mode.
   */
  public isStandalone(): boolean {
    if (typeof window === 'undefined') return false;
    return (
      window.matchMedia('(display-mode: standalone)').matches ||
      (window.navigator as unknown as { standalone?: boolean }).standalone === true
    );
  }

  /**
   * Check current network connectivity status.
   */
  public isOnline(): boolean {
    if (typeof navigator === 'undefined') return true;
    return navigator.onLine;
  }

  /**
   * Subscribe to network online/offline state.
   */
  public onNetworkStatusChange(listener: NetworkListener): () => void {
    this.networkListeners.add(listener);
    listener(this.isOnline());
    return () => this.networkListeners.delete(listener);
  }

  private notifyNetworkListeners(isOnline: boolean): void {
    this.networkListeners.forEach((listener) => {
      try {
        listener(isOnline);
      } catch (e) {
        console.error(e);
      }
    });
  }

  /**
   * Request browser notification permission for Module 5 alerts.
   */
  public async requestNotificationPermission(): Promise<NotificationPermission> {
    if (typeof window === 'undefined' || !('Notification' in window)) {
      return 'denied';
    }

    if (Notification.permission === 'granted') {
      return 'granted';
    }

    try {
      return await Notification.requestPermission();
    } catch {
      return 'denied';
    }
  }

  /**
   * Skip waiting on the new service worker and refresh the client.
   */
  public applyUpdate(): void {
    if (this.swRegistration && this.swRegistration.waiting) {
      this.swRegistration.waiting.postMessage({ type: 'SKIP_WAITING' });
    }
    window.location.reload();
  }
}

export const pwaService = new PwaService();
