const API_URL = 'includes/api.php';
let statusChart, revenueChart, agingChart, topCustomersChart;

// Format number with THB
function formatCurrency(num) {
    return 'THB ' + num.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

// Format number without currency
function formatNumber(num) {
    return num.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

document.addEventListener('DOMContentLoaded', () => {
    loadDashboardData();
    loadCharts();
    loadActivity();
    loadAlerts();
    loadColorLegend();
});

async function loadDashboardData() {
    try {
        const response = await fetch(`${API_URL}?action=dashboard`);
        const data = await response.json();
        
        if (data.success) {
            document.getElementById('totalInquiries').textContent = data.data.total_inquiries || 0;
            document.getElementById('pendingQuotes').textContent = data.data.pending_quotes || 0;
            document.getElementById('activeOrders').textContent = data.data.active_orders || 0;
            document.getElementById('totalRevenue').textContent = formatCurrency(data.data.total_revenue || 0);
        }
    } catch (error) {
        console.error('Error loading dashboard:', error);
    }
}

async function loadCharts() {
    try {
        const response = await fetch(`${API_URL}?action=dashboardCharts`);
        const data = await response.json();
        
        if (data.success) {
            // Status Distribution Chart
            const statusCtx = document.getElementById('statusChart').getContext('2d');
            statusChart = new Chart(statusCtx, {
                type: 'doughnut',
                data: {
                    labels: data.data.status_labels,
                    datasets: [{
                        data: data.data.status_counts,
                        backgroundColor: ['#667eea', '#4caf50', '#ff9800', '#f44336', '#9c27b0', '#2196f3'],
                        borderWidth: 0
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: true,
                    plugins: {
                        legend: { position: 'bottom' }
                    }
                }
            });
            
            // Revenue Trend Chart
            const revenueCtx = document.getElementById('revenueChart').getContext('2d');
            revenueChart = new Chart(revenueCtx, {
                type: 'line',
                data: {
                    labels: data.data.revenue_months,
                    datasets: [{
                        label: 'Revenue (THB)',
                        data: data.data.revenue_values,
                        borderColor: '#667eea',
                        backgroundColor: 'rgba(102, 126, 234, 0.1)',
                        fill: true,
                        tension: 0.4
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: true,
                    plugins: {
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    return 'THB ' + context.raw.toLocaleString();
                                }
                            }
                        }
                    }
                }
            });
            
            // Aging Distribution Chart
            const agingCtx = document.getElementById('agingChart').getContext('2d');
            agingChart = new Chart(agingCtx, {
                type: 'bar',
                data: {
                    labels: data.data.aging_labels,
                    datasets: [{
                        label: 'Number of Inquiries',
                        data: data.data.aging_counts,
                        backgroundColor: ['#fff3cd', '#ffe6b3', '#ffd966', '#ffc107', '#ff9800', '#f44336'],
                        borderWidth: 0
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: true,
                    plugins: {
                        legend: { display: false }
                    }
                }
            });
            
            // Top Customers Chart
            const topCtx = document.getElementById('topCustomersChart').getContext('2d');
            topCustomersChart = new Chart(topCtx, {
                type: 'bar',
                data: {
                    labels: data.data.top_customers_names,
                    datasets: [{
                        label: 'Total Spent (THB)',
                        data: data.data.top_customers_values,
                        backgroundColor: '#667eea',
                        borderRadius: 5
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: true,
                    indexAxis: 'y',
                    plugins: {
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    return 'THB ' + context.raw.toLocaleString();
                                }
                            }
                        }
                    }
                }
            });
        }
    } catch (error) {
        console.error('Error loading charts:', error);
    }
}

async function loadActivity() {
    try {
        const response = await fetch(`${API_URL}?action=recentActivity`);
        const data = await response.json();
        const activityDiv = document.getElementById('activityList');
        
        if (data.success && data.data.length > 0) {
            activityDiv.innerHTML = data.data.map(activity => `
                <div class="activity-item">
                    <div class="activity-icon ${activity.type}">
                        <i class="fas ${activity.icon}"></i>
                    </div>
                    <div class="activity-content">
                        <div class="activity-title">${escapeHtml(activity.title)}</div>
                        <div class="activity-time">${activity.time_ago}</div>
                    </div>
                </div>
            `).join('');
        } else {
            activityDiv.innerHTML = '<div class="loading">No recent activity</div>';
        }
    } catch (error) {
        console.error('Error loading activity:', error);
    }
}

async function loadAlerts() {
    try {
        const response = await fetch(`${API_URL}?action=dashboardAlerts`);
        const data = await response.json();
        const alertsDiv = document.getElementById('alertsList');
        
        if (data.success && data.data.length > 0) {
            alertsDiv.innerHTML = data.data.map(alert => `
                <div class="activity-item">
                    <div class="activity-icon">
                        <i class="fas ${alert.icon}"></i>
                    </div>
                    <div class="activity-content">
                        <div class="activity-title">${escapeHtml(alert.message)}</div>
                        <div class="activity-time">${alert.count} item(s) need attention</div>
                    </div>
                </div>
            `).join('');
        } else {
            alertsDiv.innerHTML = '<div class="loading">No active alerts</div>';
        }
    } catch (error) {
        console.error('Error loading alerts:', error);
    }
}

async function loadColorLegend() {
    try {
        const response = await fetch(`${API_URL}?action=getAgingSettings`);
        const data = await response.json();
        const legendDiv = document.getElementById('colorLegend');
        
        if (data.success && data.data.length > 0) {
            legendDiv.innerHTML = data.data.map(setting => {
                const range = setting.days_to == 999 ? `${setting.days_from}+ Days` : `${setting.days_from}-${setting.days_to} Days`;
                return `
                    <span>
                        <span class="color-box" style="background:${setting.color_code};"></span>
                        ${range}
                    </span>
                `;
            }).join('');
        } else {
            legendDiv.innerHTML = '<span>Normal</span><span>7+ Days</span><span>14+ Days</span><span>21+ Days</span><span>30+ Days</span><span>45+ Days</span><span>60+ Days</span>';
        }
    } catch (error) {
        console.error('Error loading legend:', error);
    }
}

function escapeHtml(text) {
    if (!text) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}