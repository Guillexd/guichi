export const sessionRepository = (request) => ({
    login: (credentials) => request("/login", "POST", credentials),
    logout: () => request("/logout", "POST", {}),
});
