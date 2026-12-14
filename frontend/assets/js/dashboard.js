import * as THREE from 'three';
import { OrbitControls } from 'three/addons/controls/OrbitControls.js';

const config = window.energyDashboard;
const {colors, three: sceneColors, withAlpha} = window.energyTheme;
window.energyTheme.updateCharts();
const twinContainer = document.getElementById('digitalTwin');
const inspector = document.getElementById('roomInspector');
const roomMeshes = new Map();
const raycaster = new THREE.Raycaster();
const pointer = new THREE.Vector2();
let currentRooms = [];

const scene = new THREE.Scene();
scene.background = new THREE.Color(sceneColors.background);
scene.fog = new THREE.Fog(sceneColors.background, 25, 58);

const camera = new THREE.PerspectiveCamera(45, 1, 0.1, 100);
camera.position.set(13, 14, 18);

const renderer = new THREE.WebGLRenderer({antialias: true, alpha: true});
renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));
renderer.outputColorSpace = THREE.SRGBColorSpace;
renderer.shadowMap.enabled = true;
twinContainer.replaceChildren(renderer.domElement);

const controls = new OrbitControls(camera, renderer.domElement);
controls.enableDamping = true;
controls.minDistance = 10;
controls.maxDistance = 36;
controls.maxPolarAngle = Math.PI / 2.08;
controls.target.set(0, 0, 0);

scene.add(new THREE.HemisphereLight(0xF9FAFB, 0x111827, 2.2));
const keyLight = new THREE.DirectionalLight(0xF9FAFB, 2.4);
keyLight.position.set(8, 15, 10);
keyLight.castShadow = true;
scene.add(keyLight);

function makeGrid() {
    const helper = new THREE.GridHelper(35, 35, sceneColors.telemetry, sceneColors.border);
    helper.material.opacity = 0.35;
    helper.material.transparent = true;
    return helper;
}
let grid = makeGrid();
scene.add(grid);

function colorForRoom(room) {
    if (room.is_outage) return sceneColors.critical;
    if (!room.online) return sceneColors.muted;
    const power = Number(room.power_w || 0);
    if (power >= Number(room.max_power || 1)) return sceneColors.critical;
    if (power >= Number(room.baseline_power || 1) * 1.35) return sceneColors.warning;
    return sceneColors.energy;
}

function drawLabel(canvas, text) {
    const context = canvas.getContext('2d');
    context.clearRect(0, 0, canvas.width, canvas.height);
    context.font = '700 30px Arial';
    context.textAlign = 'center';
    context.fillStyle = colors.text;
    context.fillText(text, 128, 47);
}

function makeLabel(text) {
    const canvas = document.createElement('canvas');
    canvas.width = 256;
    canvas.height = 80;
    drawLabel(canvas, text);
    const texture = new THREE.CanvasTexture(canvas);
    texture.colorSpace = THREE.SRGBColorSpace;
    const material = new THREE.SpriteMaterial({map: texture, transparent: true, depthTest: false});
    const sprite = new THREE.Sprite(material);
    sprite.scale.set(3.1, 0.95, 1);
    sprite.userData.themeRole = 'label';
    sprite.userData.labelText = text;
    return sprite;
}

function buildTwin(rooms) {
    roomMeshes.forEach((mesh) => {
        scene.remove(mesh.parent || mesh);
        mesh.geometry.dispose();
        mesh.material.dispose();
    });
    roomMeshes.clear();

    const columns = Math.min(3, Math.max(rooms.length, 1));
    rooms.forEach((room, index) => {
        const group = new THREE.Group();
        const row = Math.floor(index / columns);
        const column = index % columns;
        const x = (column - (columns - 1) / 2) * 5.1;
        const z = (row - Math.floor((rooms.length - 1) / columns) / 2) * 4.2;

        const baseGeometry = new THREE.BoxGeometry(4.4, 0.22, 3.5);
        const baseMaterial = new THREE.MeshStandardMaterial({color: sceneColors.panel, roughness: 0.9});
        const base = new THREE.Mesh(baseGeometry, baseMaterial);
        base.userData.themeRole = 'panel';
        base.position.y = 0.11;
        group.add(base);

        const geometry = new THREE.BoxGeometry(3.9, 1.35, 3);
        const material = new THREE.MeshStandardMaterial({
            color: colorForRoom(room),
            emissive: colorForRoom(room),
            emissiveIntensity: 0.14,
            roughness: 0.55,
            metalness: 0.08,
            transparent: true,
            opacity: 0.9
        });
        const roomMesh = new THREE.Mesh(geometry, material);
        roomMesh.position.y = 0.9;
        roomMesh.castShadow = true;
        roomMesh.receiveShadow = true;
        roomMesh.userData.roomId = Number(room.id);
        group.add(roomMesh);

        const label = makeLabel(room.room_code);
        label.position.set(0, 2.05, 0);
        group.add(label);

        group.position.set(x, 0, z);
        scene.add(group);
        roomMeshes.set(Number(room.id), roomMesh);
    });
}

function updateTwin(rooms) {
    rooms.forEach((room) => {
        const mesh = roomMeshes.get(Number(room.id));
        if (!mesh) return;
        const color = new THREE.Color(colorForRoom(room));
        mesh.material.color.copy(color);
        mesh.material.emissive.copy(color);
        mesh.userData.room = room;
    });
}

window.addEventListener('energythemechange', () => {
    scene.background.set(sceneColors.background);
    scene.fog.color.set(sceneColors.background);
    scene.remove(grid);
    grid.geometry.dispose();
    grid.material.dispose();
    grid = makeGrid();
    scene.add(grid);
    scene.traverse((object) => {
        if (object.userData.themeRole === 'panel') object.material.color.set(sceneColors.panel);
        if (object.userData.themeRole === 'label') {
            drawLabel(object.material.map.image, object.userData.labelText);
            object.material.map.needsUpdate = true;
        }
    });
    updateTwin(currentRooms);
});

function showInspector(room) {
    if (!room) return;
    inspector.replaceChildren();
    const wrapper = document.createElement('div');
    wrapper.className = 'inspector-grid';
    const values = [
        [room.room_code + ' · ' + room.room_name, room.status_label],
        ['Công suất', room.power_w == null ? '—' : Number(room.power_w).toLocaleString('vi-VN') + ' W'],
        ['Điện áp', room.voltage_v == null ? '—' : Number(room.voltage_v).toFixed(1) + ' V'],
        ['Dòng điện', room.current_a == null ? '—' : Number(room.current_a).toFixed(2) + ' A'],
        ['Cập nhật', room.recorded_at_local || '—']
    ];
    values.forEach(([label, value], index) => {
        const block = document.createElement('span');
        const strong = document.createElement('strong');
        strong.textContent = label + (index === 0 ? '' : ': ');
        block.append(strong, document.createTextNode(value));
        wrapper.appendChild(block);
    });
    inspector.appendChild(wrapper);
}

renderer.domElement.addEventListener('pointerdown', (event) => {
    const bounds = renderer.domElement.getBoundingClientRect();
    pointer.x = ((event.clientX - bounds.left) / bounds.width) * 2 - 1;
    pointer.y = -((event.clientY - bounds.top) / bounds.height) * 2 + 1;
    raycaster.setFromCamera(pointer, camera);
    const selected = raycaster.intersectObjects([...roomMeshes.values()], false)[0];
    if (selected) {
        showInspector(currentRooms.find((room) => Number(room.id) === selected.object.userData.roomId));
    }
});

function resizeTwin() {
    const width = twinContainer.clientWidth;
    const height = twinContainer.clientHeight;
    renderer.setSize(width, height, false);
    camera.aspect = width / height;
    camera.updateProjectionMatrix();
}
new ResizeObserver(resizeTwin).observe(twinContainer);

function animate() {
    controls.update();
    renderer.render(scene, camera);
    requestAnimationFrame(animate);
}
resizeTwin();
animate();

const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (character) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
}[character]));

function updateRoomTable(rooms) {
    const body = document.getElementById('liveRoomTable');
    body.innerHTML = rooms.map((room) => `
        <tr>
            <td><strong>${escapeHtml(room.room_code)}</strong><small>${escapeHtml(room.room_name)}</small></td>
            <td>${room.power_w == null ? '—' : Number(room.power_w).toLocaleString('vi-VN') + ' W'}</td>
            <td>${room.voltage_v == null ? '—' : Number(room.voltage_v).toFixed(1) + ' V'}</td>
            <td><span class="badge text-bg-${room.is_outage ? 'danger' : (room.online ? 'success' : 'secondary')}">${escapeHtml(room.status_label)}</span></td>
        </tr>
    `).join('');
}

async function refreshLiveData() {
    try {
        const response = await fetch(config.liveEndpoint, {cache: 'no-store'});
        if (!response.ok) throw new Error('Live API failed');
        const payload = await response.json();
        currentRooms = payload.data.rooms;
        document.getElementById('metricCurrentLoad').textContent = (payload.data.current_load_w / 1000).toFixed(2) + ' kW';
        document.getElementById('metricOnlineDevices').textContent = payload.data.online_devices + '/' + payload.data.total_devices;
        document.getElementById('metricTodayEnergy').textContent = Number(payload.data.today_energy_kwh).toFixed(2) + ' kWh';
        document.getElementById('metricOpenAnomalies').textContent = payload.data.open_anomalies;
        if (roomMeshes.size === 0) buildTwin(currentRooms);
        updateTwin(currentRooms);
        updateRoomTable(currentRooms);
    } catch (error) {
        console.error(error);
    }
}

let historyChart;
async function loadHistory() {
    try {
        const response = await fetch(config.historyEndpoint, {cache: 'no-store'});
        const payload = await response.json();
        const points = payload.data || [];
        historyChart?.destroy();
        historyChart = new Chart(document.getElementById('powerHistoryChart'), {
            type: 'line',
            data: {
                labels: points.map((point) => new Date(point.period_start.replace(' ', 'T') + 'Z').toLocaleTimeString('vi-VN', {hour: '2-digit', minute: '2-digit'})),
                datasets: [{
                    themeRole: 'energy',
                    themeFillOpacity: .1,
                    label: 'Tổng tải (kW)',
                    data: points.map((point) => Number(point.avg_power_w) / 1000),
                    borderColor: colors.energy,
                    backgroundColor: withAlpha(colors.energy, .1),
                    fill: true,
                    pointRadius: 0,
                    tension: .32
                }]
            },
            options: {
                maintainAspectRatio: false,
                interaction: {intersect: false, mode: 'index'},
                plugins: {legend: {labels: {color: colors.muted}}},
                scales: {
                    x: {ticks: {color: colors.muted, maxTicksLimit: 8}, grid: {color: colors.border}},
                    y: {ticks: {color: colors.muted}, grid: {color: colors.border}}
                }
            }
        });
    } catch (error) {
        console.error(error);
    }
}

const scenarioSelect = document.getElementById('simulatorScenario');
const scenarioButton = document.getElementById('applySimulatorScenarioBtn');
const scenarioStatus = document.getElementById('simulatorScenarioStatus');

scenarioButton?.addEventListener('click', async () => {
    scenarioButton.disabled = true;
    scenarioSelect.disabled = true;
    scenarioButton.innerHTML = '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>Đang đồng bộ...';
    scenarioStatus.className = 'small mt-2 mb-0 text-secondary';
    scenarioStatus.textContent = 'Đang lấy số đo từ simulator cho các phòng...';

    try {
        const response = await fetch(config.simulatorSyncEndpoint, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': config.csrfToken
            },
            body: JSON.stringify({scenario: scenarioSelect.value})
        });
        const payload = await response.json();
        if (!payload || typeof payload !== 'object') {
            throw new Error('Phản hồi đồng bộ không hợp lệ.');
        }
        if (!response.ok || !payload.success) {
            if (Number(payload.synced) > 0) {
                scenarioStatus.className = 'small mt-2 mb-0 text-warning';
                scenarioStatus.textContent = `Đã đồng bộ ${payload.synced} phòng; ${payload.failed} phòng chưa thành công.`;
                await Promise.all([refreshLiveData(), loadHistory()]);
                return;
            }
            throw new Error(payload.message || 'Không thể đồng bộ simulator.');
        }

        scenarioStatus.className = 'small mt-2 mb-0 text-success';
        scenarioStatus.textContent = `Đã đồng bộ ${payload.synced} phòng. Dashboard đang cập nhật...`;
        await Promise.all([refreshLiveData(), loadHistory()]);
    } catch (error) {
        scenarioStatus.className = 'small mt-2 mb-0 text-danger';
        scenarioStatus.textContent = error.message || 'Không thể đồng bộ simulator.';
    } finally {
        scenarioButton.disabled = false;
        scenarioSelect.disabled = false;
        scenarioButton.innerHTML = '<i class="bi bi-arrow-repeat me-1"></i>Áp dụng &amp; đồng bộ ngay';
    }
});

refreshLiveData();
loadHistory();
setInterval(refreshLiveData, 10000);
setInterval(loadHistory, 60000);
