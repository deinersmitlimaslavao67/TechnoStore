export class SessionStore {
  #user = null;
  #listeners = new Set();

  get user() {
    return this.#user;
  }

  isAuthenticated() {
    return Boolean(this.#user);
  }

  isAdmin() {
    return Boolean(this.#user && this.#user.rol === 'ADMINISTRADOR');
  }

  setUser(user) {
    this.#user = user || null;
    try {
      if (this.#user) localStorage.setItem('currentUser', JSON.stringify(this.#user));
      else localStorage.removeItem('currentUser');
    } catch {
      // Ignora bloqueos de almacenamiento privado
    }
    this.#notify();
  }

  subscribe(listener) {
    this.#listeners.add(listener);
    return () => this.#listeners.delete(listener);
  }

  #notify() {
    this.#listeners.forEach(listener => listener(this.#user));
  }
}
