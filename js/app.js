/**
 * 员工考勤与工资管理系统 - 管理端 JavaScript
 */

// API 基础路径
const API_BASE = 'api';

// 当前状态
let state = {
    employees: [],
    projects: [],
    currentPage: 'dashboard'
};

// 页面加载完成后初始化
document.addEventListener('DOMContentLoaded', function() {
    // 设置默认月份
    const currentMonth = new Date().toISOString().slice(0, 7);
    document.querySelectorAll('input[type="month"]').forEach(input => {
        input.value = currentMonth;
    });
    
    // 绑定导航事件
    document.querySelectorAll('.nav-tab').forEach(tab => {
        tab.addEventListener('click', function() {
            showPage(this.dataset.page);
        });
    });
    
    // 初始加载数据
    loadProjects();
    loadEmployees();
    loadDashboardStats();
});

// ==================== 页面切换 ====================

function showPage(pageName) {
    // 切换导航标签
    document.querySelectorAll('.nav-tab').forEach(tab => {
        tab.classList.toggle('active', tab.dataset.page === pageName);
    });
    
    // 切换页面
    document.querySelectorAll('.page').forEach(page => {
        page.classList.toggle('active', page.id === pageName);
    });
    
    state.currentPage = pageName;
    
    // 加载页面数据
    switch(pageName) {
        case 'dashboard':
            loadDashboardStats();
            break;
        case 'employees':
            loadEmployees();
            break;
        case 'projects':
            loadProjects();
            break;
        case 'attendance':
            loadAttendance();
            break;
        case 'payments':
            loadPayments();
            break;
        case 'salary':
            loadSalary();
            break;
    }
}

// ==================== API 请求封装 ====================

async function api(endpoint, options = {}) {
    const url = `${API_BASE}/${endpoint}`;
    const config = {
        headers: {
            'Content-Type': 'application/json',
            ...options.headers
        },
        ...options
    };
    
    if (options.body && typeof options.body === 'object') {
        config.body = JSON.stringify(options.body);
    }
    
    try {
        const response = await fetch(url, config);
        const data = await response.json();
        
        if (!response.ok) {
            throw new Error(data.error || '请求失败');
        }
        
        return data;
    } catch (error) {
        showToast(error.message, 'error');
        throw error;
    }
}

// ==================== 首页统计 ====================

async function loadDashboardStats() {
    const month = document.getElementById('dashboard-month').value;
    
    try {
        const result = await api(`salary.php?month=${month}`);
        const { list, summary } = result.data;
        
        // 统计卡片
        const statsHtml = `
            <div class="stat-card">
                <div class="stat-value">${summary.total_employees}</div>
                <div class="stat-label">员工人数</div>
            </div>
            <div class="stat-card">
                <div class="stat-value">${summary.total_work_days.toFixed(1)}</div>
                <div class="stat-label">总工天</div>
            </div>
            <div class="stat-card">
                <div class="stat-value">¥${summary.total_salary.toFixed(0)}</div>
                <div class="stat-label">总工资</div>
            </div>
            <div class="stat-card">
                <div class="stat-value">¥${summary.total_paid.toFixed(0)}</div>
                <div class="stat-label">已支付</div>
            </div>
            <div class="stat-card">
                <div class="stat-value">¥${summary.total_remaining.toFixed(0)}</div>
                <div class="stat-label">待支付</div>
            </div>
        `;
        document.getElementById('dashboard-stats').innerHTML = statsHtml;
        
        // 工资列表
        const listHtml = list.map(item => `
            <tr>
                <td>${item.name}</td>
                <td>${item.work_days}</td>
                <td>¥${item.total_salary.toFixed(0)}</td>
                <td>¥${item.total_paid.toFixed(0)}</td>
                <td style="color: ${item.remaining_salary > 0 ? 'var(--danger)' : 'var(--success)'}">
                    ¥${item.remaining_salary.toFixed(0)}
                </td>
            </tr>
        `).join('');
        document.getElementById('dashboard-salary-list').innerHTML = listHtml || '<tr><td colspan="5" class="empty-state">暂无数据</td></tr>';
        
    } catch (error) {
        console.error('加载统计数据失败:', error);
    }
}

// ==================== 员工管理 ====================

async function loadEmployees() {
    const search = document.getElementById('employee-search')?.value || '';
    const projectId = document.getElementById('employee-project-filter')?.value || '';
    
    try {
        let url = 'employees.php?status=active';
        if (search) url += `&search=${encodeURIComponent(search)}`;
        if (projectId) url += `&project_id=${projectId}`;
        
        const result = await api(url);
        state.employees = result.data;
        
        const html = state.employees.map(emp => `
            <tr>
                <td><strong>${emp.name}</strong></td>
                <td>${emp.phone || '-'}</td>
                <td>¥${emp.daily_wage}</td>
                <td>${emp.project_name || '-'}</td>
                <td><code>${emp.login_code}</code></td>
                <td>
                    <div class="btn-group">
                        <button class="btn btn-sm btn-outline" onclick="editEmployee(${emp.id})">编辑</button>
                        <button class="btn btn-sm btn-danger" onclick="deleteEmployee(${emp.id})">删除</button>
                    </div>
                </td>
            </tr>
        `).join('');
        
        document.getElementById('employee-list').innerHTML = html || '<tr><td colspan="6" class="empty-state">暂无员工</td></tr>';
        
        // 更新项目筛选下拉
        updateProjectFilter();
        
    } catch (error) {
        console.error('加载员工失败:', error);
    }
}

function updateProjectFilter() {
    const select = document.getElementById('employee-project-filter');
    if (!select) return;
    
    const currentValue = select.value;
    select.innerHTML = '<option value="">全部项目</option>';
    state.projects.forEach(p => {
        select.innerHTML += `<option value="${p.id}">${p.name}</option>`;
    });
    select.value = currentValue;
}

function showEmployeeModal(id = null) {
    document.getElementById('employee-form').reset();
    document.getElementById('employee-id').value = '';
    document.getElementById('employee-modal-title').textContent = id ? '编辑员工' : '添加员工';
    
    // 填充项目下拉
    const projectSelect = document.getElementById('employee-project');
    projectSelect.innerHTML = '<option value="">无</option>';
    state.projects.forEach(p => {
        projectSelect.innerHTML += `<option value="${p.id}">${p.name}</option>`;
    });
    
    // 设置默认入职日期
    document.getElementById('employee-hiredate').value = new Date().toISOString().slice(0, 10);
    
    if (id) {
        // 加载员工信息
        const emp = state.employees.find(e => e.id === id);
        if (emp) {
            document.getElementById('employee-id').value = emp.id;
            document.getElementById('employee-name').value = emp.name;
            document.getElementById('employee-phone').value = emp.phone || '';
            document.getElementById('employee-idcard').value = emp.id_card || '';
            document.getElementById('employee-wage').value = emp.daily_wage;
            document.getElementById('employee-project').value = emp.project_id || '';
            document.getElementById('employee-hiredate').value = emp.hire_date || '';
            document.getElementById('employee-bank-account').value = emp.bank_account || '';
            document.getElementById('employee-bank-name').value = emp.bank_name || '';
            document.getElementById('employee-emergency-contact').value = emp.emergency_contact || '';
            document.getElementById('employee-emergency-phone').value = emp.emergency_phone || '';
            document.getElementById('employee-remark').value = emp.remark || '';
        }
    }
    
    showModal('employee-modal');
}

function editEmployee(id) {
    showEmployeeModal(id);
}

async function saveEmployee() {
    const id = document.getElementById('employee-id').value;
    const data = {
        name: document.getElementById('employee-name').value,
        phone: document.getElementById('employee-phone').value,
        id_card: document.getElementById('employee-idcard').value,
        daily_wage: parseFloat(document.getElementById('employee-wage').value) || 0,
        project_id: document.getElementById('employee-project').value || null,
        hire_date: document.getElementById('employee-hiredate').value,
        bank_account: document.getElementById('employee-bank-account').value,
        bank_name: document.getElementById('employee-bank-name').value,
        emergency_contact: document.getElementById('employee-emergency-contact').value,
        emergency_phone: document.getElementById('employee-emergency-phone').value,
        remark: document.getElementById('employee-remark').value
    };
    
    if (!data.name) {
        showToast('请填写员工姓名', 'error');
        return;
    }
    
    try {
        if (id) {
            data.id = id;
            await api('employees.php', { method: 'PUT', body: data });
            showToast('员工信息已更新');
        } else {
            await api('employees.php', { method: 'POST', body: data });
            showToast('员工添加成功');
        }
        
        closeModal('employee-modal');
        loadEmployees();
        
    } catch (error) {
        console.error('保存员工失败:', error);
    }
}

async function deleteEmployee(id) {
    if (!confirm('确定要删除此员工吗？')) return;
    
    try {
        await api('employees.php', { method: 'DELETE', body: { id } });
        showToast('员工已删除');
        loadEmployees();
    } catch (error) {
        console.error('删除员工失败:', error);
    }
}

// ==================== 项目管理 ====================

async function loadProjects() {
    try {
        const result = await api('projects.php?status=active');
        state.projects = result.data;
        
        const html = state.projects.map(p => `
            <tr>
                <td><strong>${p.name}</strong></td>
                <td>${p.location || '-'}</td>
                <td>${p.employee_count || 0}</td>
                <td><span class="tag tag-success">进行中</span></td>
                <td>
                    <div class="btn-group">
                        <button class="btn btn-sm btn-outline" onclick="editProject(${p.id})">编辑</button>
                        <button class="btn btn-sm btn-danger" onclick="deleteProject(${p.id})">删除</button>
                    </div>
                </td>
            </tr>
        `).join('');
        
        document.getElementById('project-list').innerHTML = html || '<tr><td colspan="5" class="empty-state">暂无项目</td></tr>';
        
    } catch (error) {
        console.error('加载项目失败:', error);
    }
}

function showProjectModal(id = null) {
    document.getElementById('project-form').reset();
    document.getElementById('project-id').value = '';
    document.getElementById('project-modal-title').textContent = id ? '编辑项目' : '添加项目';
    
    if (id) {
        const proj = state.projects.find(p => p.id === id);
        if (proj) {
            document.getElementById('project-id').value = proj.id;
            document.getElementById('project-name').value = proj.name;
            document.getElementById('project-location').value = proj.location || '';
            document.getElementById('project-description').value = proj.description || '';
        }
    }
    
    showModal('project-modal');
}

function editProject(id) {
    showProjectModal(id);
}

async function saveProject() {
    const id = document.getElementById('project-id').value;
    const data = {
        name: document.getElementById('project-name').value,
        location: document.getElementById('project-location').value,
        description: document.getElementById('project-description').value
    };
    
    if (!data.name) {
        showToast('请填写项目名称', 'error');
        return;
    }
    
    try {
        if (id) {
            data.id = id;
            await api('projects.php', { method: 'PUT', body: data });
            showToast('项目信息已更新');
        } else {
            await api('projects.php', { method: 'POST', body: data });
            showToast('项目添加成功');
        }
        
        closeModal('project-modal');
        loadProjects();
        
    } catch (error) {
        console.error('保存项目失败:', error);
    }
}

async function deleteProject(id) {
    if (!confirm('确定要删除此项目吗？')) return;
    
    try {
        await api('projects.php', { method: 'DELETE', body: { id } });
        showToast('项目已删除');
        loadProjects();
    } catch (error) {
        console.error('删除项目失败:', error);
    }
}

// ==================== 考勤管理 ====================

async function loadAttendance() {
    const month = document.getElementById('attendance-month').value;
    const employeeId = document.getElementById('attendance-employee-filter').value;
    
    // 更新员工筛选下拉
    const empSelect = document.getElementById('attendance-employee-filter');
    if (empSelect.options.length <= 1) {
        empSelect.innerHTML = '<option value="">全部员工</option>';
        state.employees.forEach(e => {
            empSelect.innerHTML += `<option value="${e.id}">${e.name}</option>`;
        });
    }
    
    try {
        let url = `attendance.php?month=${month}`;
        if (employeeId) url += `&employee_id=${employeeId}`;
        
        const result = await api(url);
        
        const html = result.data.map(a => `
            <tr>
                <td>${a.date}</td>
                <td>${a.employee_name}</td>
                <td>${a.score}</td>
                <td>${a.work_hours}h</td>
                <td>${a.overtime_hours}h</td>
                <td>${a.remark || '-'}</td>
                <td>
                    <button class="btn btn-sm btn-danger" onclick="deleteAttendance(${a.id})">删除</button>
                </td>
            </tr>
        `).join('');
        
        document.getElementById('attendance-list').innerHTML = html || '<tr><td colspan="7" class="empty-state">暂无考勤记录</td></tr>';
        
    } catch (error) {
        console.error('加载考勤失败:', error);
    }
}

async function deleteAttendance(id) {
    if (!confirm('确定要删除此考勤记录吗？')) return;
    
    try {
        await api('attendance.php', { method: 'DELETE', body: { id } });
        showToast('考勤记录已删除');
        loadAttendance();
    } catch (error) {
        console.error('删除考勤失败:', error);
    }
}

function showBatchAttendanceModal() {
    // 填充员工列表
    const container = document.getElementById('batch-attendance-employees');
    container.innerHTML = state.employees.map(e => `
        <label class="checkbox-item">
            <input type="checkbox" value="${e.id}">
            ${e.name}
        </label>
    `).join('');
    
    document.getElementById('batch-attendance-month').value = new Date().toISOString().slice(0, 7);
    document.getElementById('batch-attendance-dates').value = '';
    document.getElementById('batch-attendance-score').value = '10';
    document.getElementById('batch-attendance-hours').value = '10';
    document.getElementById('batch-attendance-overtime').value = '0';
    document.getElementById('batch-attendance-remark').value = '';
    
    showModal('batch-attendance-modal');
}

async function submitBatchAttendance() {
    const employeeIds = [];
    document.querySelectorAll('#batch-attendance-employees input:checked').forEach(cb => {
        employeeIds.push(parseInt(cb.value));
    });
    
    if (employeeIds.length === 0) {
        showToast('请选择员工', 'error');
        return;
    }
    
    const month = document.getElementById('batch-attendance-month').value;
    const datesStr = document.getElementById('batch-attendance-dates').value;
    
    if (!month && !datesStr) {
        showToast('请选择月份或日期', 'error');
        return;
    }
    
    const data = {
        action: 'batch_add',
        employee_ids: employeeIds,
        month: month,
        dates: datesStr ? datesStr.split(',').map(d => d.trim()) : null,
        score: parseFloat(document.getElementById('batch-attendance-score').value) || 10,
        work_hours: parseFloat(document.getElementById('batch-attendance-hours').value) || 10,
        overtime_hours: parseFloat(document.getElementById('batch-attendance-overtime').value) || 0,
        remark: document.getElementById('batch-attendance-remark').value
    };
    
    try {
        const result = await api('attendance.php', { method: 'POST', body: data });
        showToast(result.message);
        closeModal('batch-attendance-modal');
        loadAttendance();
    } catch (error) {
        console.error('批量添加考勤失败:', error);
    }
}

function showBatchDeleteAttendanceModal() {
    const container = document.getElementById('batch-delete-attendance-employees');
    container.innerHTML = state.employees.map(e => `
        <label class="checkbox-item">
            <input type="checkbox" value="${e.id}">
            ${e.name}
        </label>
    `).join('');
    
    document.getElementById('batch-delete-attendance-month').value = new Date().toISOString().slice(0, 7);
    
    showModal('batch-delete-attendance-modal');
}

async function submitBatchDeleteAttendance() {
    const employeeIds = [];
    document.querySelectorAll('#batch-delete-attendance-employees input:checked').forEach(cb => {
        employeeIds.push(parseInt(cb.value));
    });
    
    if (employeeIds.length === 0) {
        showToast('请选择员工', 'error');
        return;
    }
    
    const month = document.getElementById('batch-delete-attendance-month').value;
    if (!month) {
        showToast('请选择月份', 'error');
        return;
    }
    
    if (!confirm('确定要删除所选员工在指定月份的所有考勤记录吗？')) return;
    
    try {
        const result = await api('attendance.php', { 
            method: 'POST', 
            body: {
                action: 'batch_delete',
                employee_ids: employeeIds,
                month: month
            }
        });
        showToast(result.message);
        closeModal('batch-delete-attendance-modal');
        loadAttendance();
    } catch (error) {
        console.error('批量删除考勤失败:', error);
    }
}

// ==================== 开支管理 ====================

async function loadPayments() {
    const month = document.getElementById('payment-month').value;
    const employeeId = document.getElementById('payment-employee-filter').value;
    
    // 更新员工筛选下拉
    const empSelect = document.getElementById('payment-employee-filter');
    if (empSelect.options.length <= 1) {
        empSelect.innerHTML = '<option value="">全部员工</option>';
        state.employees.forEach(e => {
            empSelect.innerHTML += `<option value="${e.id}">${e.name}</option>`;
        });
    }
    
    try {
        let url = `payments.php?month=${month}`;
        if (employeeId) url += `&employee_id=${employeeId}`;
        
        const result = await api(url);
        
        const html = result.data.map(p => `
            <tr>
                <td>${p.date}</td>
                <td>${p.employee_name}</td>
                <td>¥${p.amount}</td>
                <td>${getPaymentTypeLabel(p.payment_type)}</td>
                <td>${p.remark || '-'}</td>
                <td>
                    <button class="btn btn-sm btn-danger" onclick="deletePayment(${p.id})">删除</button>
                </td>
            </tr>
        `).join('');
        
        document.getElementById('payment-list').innerHTML = html || '<tr><td colspan="6" class="empty-state">暂无开支记录</td></tr>';
        
    } catch (error) {
        console.error('加载开支失败:', error);
    }
}

function getPaymentTypeLabel(type) {
    const types = {
        'cash': '现金',
        'bank': '银行打卡',
        'other': '其他'
    };
    return types[type] || type;
}

async function deletePayment(id) {
    if (!confirm('确定要删除此开支记录吗？')) return;
    
    try {
        await api('payments.php', { method: 'DELETE', body: { id } });
        showToast('开支记录已删除');
        loadPayments();
    } catch (error) {
        console.error('删除开支失败:', error);
    }
}

function showBatchPaymentModal() {
    const tbody = document.getElementById('batch-payment-list');
    tbody.innerHTML = state.employees.map(e => `
        <tr>
            <td>${e.name}</td>
            <td><input type="number" class="form-control" data-employee-id="${e.id}" style="width:120px" step="0.01" value="0"></td>
            <td><input type="text" class="form-control" data-employee-id="${e.id}" data-field="remark" placeholder="备注"></td>
        </tr>
    `).join('');
    
    document.getElementById('batch-payment-date').value = new Date().toISOString().slice(0, 10);
    document.getElementById('batch-payment-type').value = 'cash';
    
    showModal('batch-payment-modal');
}

async function submitBatchPayment() {
    const date = document.getElementById('batch-payment-date').value;
    const paymentType = document.getElementById('batch-payment-type').value;
    
    const payments = [];
    document.querySelectorAll('#batch-payment-list input[data-employee-id]:not([data-field])').forEach(input => {
        const amount = parseFloat(input.value) || 0;
        if (amount > 0) {
            const employeeId = input.dataset.employeeId;
            const remarkInput = document.querySelector(`#batch-payment-list input[data-employee-id="${employeeId}"][data-field="remark"]`);
            payments.push({
                employee_id: parseInt(employeeId),
                amount: amount,
                date: date,
                payment_type: paymentType,
                remark: remarkInput?.value || ''
            });
        }
    });
    
    if (payments.length === 0) {
        showToast('请至少填写一条非零金额的开支', 'error');
        return;
    }
    
    try {
        const result = await api('payments.php', { 
            method: 'POST', 
            body: {
                action: 'batch_add',
                payments: payments
            }
        });
        showToast(result.message);
        closeModal('batch-payment-modal');
        loadPayments();
    } catch (error) {
        console.error('批量添加开支失败:', error);
    }
}

function showBatchDeletePaymentModal() {
    const container = document.getElementById('batch-delete-payment-employees');
    container.innerHTML = state.employees.map(e => `
        <label class="checkbox-item">
            <input type="checkbox" value="${e.id}">
            ${e.name}
        </label>
    `).join('');
    
    document.getElementById('batch-delete-payment-month').value = new Date().toISOString().slice(0, 7);
    
    showModal('batch-delete-payment-modal');
}

async function submitBatchDeletePayment() {
    const employeeIds = [];
    document.querySelectorAll('#batch-delete-payment-employees input:checked').forEach(cb => {
        employeeIds.push(parseInt(cb.value));
    });
    
    if (employeeIds.length === 0) {
        showToast('请选择员工', 'error');
        return;
    }
    
    const month = document.getElementById('batch-delete-payment-month').value;
    if (!month) {
        showToast('请选择月份', 'error');
        return;
    }
    
    if (!confirm('确定要删除所选员工在指定月份的所有开支记录吗？')) return;
    
    try {
        const result = await api('payments.php', { 
            method: 'POST', 
            body: {
                action: 'batch_delete',
                employee_ids: employeeIds,
                month: month
            }
        });
        showToast(result.message);
        closeModal('batch-delete-payment-modal');
        loadPayments();
    } catch (error) {
        console.error('批量删除开支失败:', error);
    }
}

// ==================== 工资统计 ====================

async function loadSalary() {
    const month = document.getElementById('salary-month').value;
    
    try {
        const result = await api(`salary.php?month=${month}`);
        const { list, summary } = result.data;
        
        // 统计卡片
        const statsHtml = `
            <div class="stat-card">
                <div class="stat-value">¥${summary.total_salary.toFixed(0)}</div>
                <div class="stat-label">总工资</div>
            </div>
            <div class="stat-card">
                <div class="stat-value">¥${summary.total_cash.toFixed(0)}</div>
                <div class="stat-label">现金支出</div>
            </div>
            <div class="stat-card">
                <div class="stat-value">¥${summary.total_bank.toFixed(0)}</div>
                <div class="stat-label">银行打卡</div>
            </div>
            <div class="stat-card">
                <div class="stat-value">¥${summary.total_paid.toFixed(0)}</div>
                <div class="stat-label">已支付</div>
            </div>
            <div class="stat-card">
                <div class="stat-value">¥${summary.total_remaining.toFixed(0)}</div>
                <div class="stat-label">待支付</div>
            </div>
        `;
        document.getElementById('salary-stats').innerHTML = statsHtml;
        
        // 工资列表
        const listHtml = list.map(item => `
            <tr>
                <td><strong>${item.name}</strong></td>
                <td>${item.project_name || '-'}</td>
                <td>¥${item.daily_wage}</td>
                <td>${item.total_score}</td>
                <td>${item.work_days}</td>
                <td>¥${item.total_salary.toFixed(0)}</td>
                <td>¥${item.cash_amount.toFixed(0)}</td>
                <td>¥${item.bank_amount.toFixed(0)}</td>
                <td>¥${item.other_amount.toFixed(0)}</td>
                <td>¥${item.total_paid.toFixed(0)}</td>
                <td style="color: ${item.remaining_salary > 0 ? 'var(--danger)' : 'var(--success)'}; font-weight: bold;">
                    ¥${item.remaining_salary.toFixed(0)}
                </td>
            </tr>
        `).join('');
        
        document.getElementById('salary-list').innerHTML = listHtml || '<tr><td colspan="11" class="empty-state">暂无数据</td></tr>';
        
    } catch (error) {
        console.error('加载工资统计失败:', error);
    }
}

// ==================== 数据导出 ====================

function exportData() {
    const month = document.getElementById('dashboard-month').value;
    window.location.href = `api/export.php?month=${month}&type=csv`;
}

// ==================== 模态框操作 ====================

function showModal(id) {
    document.getElementById(id).classList.add('show');
}

function closeModal(id) {
    document.getElementById(id).classList.remove('show');
}

// 点击模态框外部关闭
document.addEventListener('click', function(e) {
    if (e.target.classList.contains('modal')) {
        e.target.classList.remove('show');
    }
});

// ==================== Toast 提示 ====================

function showToast(message, type = 'success') {
    const container = document.getElementById('toast-container');
    const toast = document.createElement('div');
    toast.className = `toast ${type}`;
    toast.innerHTML = `
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            ${type === 'success' 
                ? '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline>'
                : '<circle cx="12" cy="12" r="10"></circle><line x1="15" y1="9" x2="9" y2="15"></line><line x1="9" y1="9" x2="15" y2="15"></line>'
            }
        </svg>
        <span>${message}</span>
    `;
    container.appendChild(toast);
    
    setTimeout(() => {
        toast.remove();
    }, 3000);
}
