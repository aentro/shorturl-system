/**
 * SessionManager - 管理用户会话
 */
class SessionManager {
    static SESSION_KEY = 'user_session';

    /**
     * 保存用户会话信息
     * @param {string} uid - 用户ID
     * @param {string} accessToken - 访问令牌
     */
    static saveSession(uid, accessToken) {
        const session = {
            uid,
            accessToken,
            expiresAt: new Date().getTime() + 24 * 60 * 60 * 1000 // 24小时有效期
        };
        localStorage.setItem(this.SESSION_KEY, JSON.stringify(session));
    }

    /**
     * 获取当前会话
     * @returns {Object|null} - 会话信息或null
     */
    static getSession() {
        const session = localStorage.getItem(this.SESSION_KEY);
        if (!session) return null;
        
        const parsed = JSON.parse(session);
        // 检查会话是否过期
        if (new Date().getTime() > parsed.expiresAt) {
            this.clearSession();
            return null;
        }
        
        return parsed;
    }

    /**
     * 清除会话
     */
    static clearSession() {
        localStorage.removeItem(this.SESSION_KEY);
    }

    /**
     * 检查用户是否已登录
     * @returns {boolean} - 是否已登录
     */
    static isLoggedIn() {
        return !!this.getSession();
    }

    /**
     * 获取访问令牌
     * @returns {string|null} - 访问令牌或null
     */
    static getAccessToken() {
        const session = this.getSession();
        return session?.accessToken || null;
    }

    /**
     * 获取用户ID
     * @returns {string|null} - 用户ID或null
     */
    static getUid() {
        const session = this.getSession();
        return session?.uid || null;
    }
}

// HTTP请求工具类
class HttpClient {
    /**
     * 发送带会话的POST请求
     * @param {string} url - 请求URL
     * @param {Object} data - 请求数据
     * @returns {Promise<Object>} - 响应数据
     */
    static async postWithSession(url, data = {}) {
        const session = SessionManager.getSession();
        if (!session) {
            throw new Error('未登录');
        }
        
        // 添加会话信息到请求数据
        const requestData = {
            ...data,
            uid: session.uid,
            access_token: session.accessToken
        };
        
        const response = await fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded'
            },
            body: new URLSearchParams(requestData)
        });
        
        if (!response.ok) {
            throw new Error(`HTTP错误，状态码: ${response.status}`);
        }
        
        return response.json();
    }
}    