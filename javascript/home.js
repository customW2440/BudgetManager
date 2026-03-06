/*
document.addEventListener("DOMContentLoaded", () => {
    // Username (placeholder for now)
    const username = localStorage.getItem("username") || "Alex";
    const usernameSpan = document.getElementById("username");

    if (usernameSpan) {
        usernameSpan.textContent = username;
    }

    // Get canvas
    const canvas = document.getElementById("moneyChart");
    if (!canvas) {
        console.error("Canvas #moneyChart not found");
        return;
    }

    // Create chart
    new Chart(canvas, {
        type: "bar",
        data: {
            labels: ["Income", "Expenses", "Savings"],
            datasets: [{
                label: "Money Overview",
                data: [1200, 700, 500],
                borderWidth: 1
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: {
                    beginAtZero: true
                }
            },
            plugins: {
                legend: {
                    display: false
                }
            }
        }
    });
});
*/

document.addEventListener("DOMContentLoaded", () => {
    // Canvas
    const canvas = document.getElementById("moneyChart");
    if (!canvas) return;

    new Chart(canvas, {
        type: "line",
        data: {
            labels: ["Income", "Expenses", "Savings"],
            datasets: [{
                label: "Money Flow",
                data: [1200, 700, 500],
                tension: 0.4,          // smooth curve
                pointRadius: 6,
                pointHoverRadius: 8,
                fill: false,
                borderWidth: 3
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: {
                    beginAtZero: true
                }
            },
            plugins: {
                legend: {
                    display: false
                }
            }
        }
    });
});
