// CmsPro TURN 中继服务（turnserver 本地服务拓展）
//
// 读取运行配置文件（--config 或环境变量 CMSPRO_TURN_CONFIG），基于 pion/turn
// 启动标准 TURN 服务：支持 TURN REST 临时凭证认证（static-auth-secret）、
// UDP/TCP 监听、中继端口范围，并提供本机状态接口供 CmsproTurn 管理面板读取。
package main

import (
	"context"
	"encoding/json"
	"errors"
	"flag"
	"fmt"
	"io"
	"log"
	"net"
	"net/http"
	"os"
	"os/signal"
	"path/filepath"
	"strconv"
	"strings"
	"sync/atomic"
	"syscall"
	"time"

	"github.com/pion/logging"
	"github.com/pion/turn/v4"
)

const version = "1.0.0"

// Config 运行配置（由 CmsproTurn 应用生成到 storage/app_cmspro_turn/config/turn.json）。
type Config struct {
	ListenHost   string `json:"listen_host"`
	ListenPort   int    `json:"listen_port"`
	PublicIP     string `json:"public_ip"`
	Realm        string `json:"realm"`
	AuthSecret   string `json:"auth_secret"`
	RelayMinPort int    `json:"relay_min_port"`
	RelayMaxPort int    `json:"relay_max_port"`
	AllowTCP     bool   `json:"allow_tcp"`
	LogLevel     string `json:"log_level"`
	LogFile      string `json:"log_file"`
	StatusListen string `json:"status_listen"`
}

func defaultConfig() Config {
	return Config{
		ListenHost:   "0.0.0.0",
		ListenPort:   3478,
		Realm:        "cmspro.turn",
		RelayMinPort: 49160,
		RelayMaxPort: 49200,
		AllowTCP:     true,
		LogLevel:     "info",
		StatusListen: "127.0.0.1:19478",
	}
}

func loadConfig(path string) (Config, error) {
	cfg := defaultConfig()

	data, err := os.ReadFile(path)
	if err != nil {
		return cfg, fmt.Errorf("读取配置文件失败: %w", err)
	}
	if err := json.Unmarshal(data, &cfg); err != nil {
		return cfg, fmt.Errorf("解析配置文件失败: %w", err)
	}

	cfg.ListenHost = strings.TrimSpace(cfg.ListenHost)
	if cfg.ListenHost == "" {
		cfg.ListenHost = "0.0.0.0"
	}
	cfg.PublicIP = strings.TrimSpace(cfg.PublicIP)
	cfg.Realm = strings.TrimSpace(cfg.Realm)
	if cfg.Realm == "" {
		cfg.Realm = "cmspro.turn"
	}
	if cfg.ListenPort <= 0 || cfg.ListenPort > 65535 {
		return cfg, fmt.Errorf("listen_port 不合法: %d", cfg.ListenPort)
	}
	if strings.TrimSpace(cfg.AuthSecret) == "" {
		return cfg, errors.New("auth_secret 不能为空")
	}
	if cfg.RelayMinPort < 1024 || cfg.RelayMaxPort > 65535 || cfg.RelayMinPort > cfg.RelayMaxPort {
		return cfg, fmt.Errorf("relay 端口范围不合法: %d-%d", cfg.RelayMinPort, cfg.RelayMaxPort)
	}
	if strings.TrimSpace(cfg.LogLevel) == "" {
		cfg.LogLevel = "info"
	}
	if strings.TrimSpace(cfg.StatusListen) == "" {
		cfg.StatusListen = "127.0.0.1:19478"
	}

	return cfg, nil
}

func parseLogLevel(level string) logging.LogLevel {
	switch strings.ToLower(strings.TrimSpace(level)) {
	case "trace":
		return logging.LogLevelTrace
	case "debug":
		return logging.LogLevelDebug
	case "warn", "warning":
		return logging.LogLevelWarn
	case "error":
		return logging.LogLevelError
	default:
		return logging.LogLevelInfo
	}
}

func openLogWriter(path string) (io.Writer, func()) {
	if strings.TrimSpace(path) == "" {
		return os.Stderr, func() {}
	}

	_ = os.MkdirAll(filepath.Dir(path), 0755)
	f, err := os.OpenFile(path, os.O_CREATE|os.O_APPEND|os.O_WRONLY, 0600)
	if err != nil {
		return os.Stderr, func() {}
	}

	return io.MultiWriter(os.Stderr, f), func() { _ = f.Close() }
}

func main() {
	configPath := flag.String("config", "", "运行配置文件路径（默认读取环境变量 CMSPRO_TURN_CONFIG）")
	flag.Parse()

	path := strings.TrimSpace(*configPath)
	if path == "" {
		path = strings.TrimSpace(os.Getenv("CMSPRO_TURN_CONFIG"))
	}
	if path == "" {
		log.Fatal("未指定配置文件：请使用 --config 参数或设置 CMSPRO_TURN_CONFIG 环境变量")
	}
	absPath, err := filepath.Abs(path)
	if err != nil {
		log.Fatalf("配置文件路径解析失败: %v", err)
	}
	path = absPath

	cfg, err := loadConfig(path)
	if err != nil {
		log.Fatalf("加载配置失败: %v", err)
	}

	writer, closeLog := openLogWriter(cfg.LogFile)
	defer closeLog()
	log.SetOutput(writer)

	factory := logging.NewDefaultLoggerFactory()
	factory.Writer = writer
	factory.DefaultLogLevel = parseLogLevel(cfg.LogLevel)
	turnLogger := factory.NewLogger("turnserver")

	var authSuccess uint64
	var authFailed uint64

	restAuth := turn.LongTermTURNRESTAuthHandler(cfg.AuthSecret, turnLogger)
	authHandler := func(username, realm string, srcAddr net.Addr) ([]byte, bool) {
		key, ok := restAuth(username, realm, srcAddr)
		if ok {
			atomic.AddUint64(&authSuccess, 1)
		} else {
			atomic.AddUint64(&authFailed, 1)
		}
		return key, ok
	}

	relayIP := resolveRelayIP(cfg, turnLogger)

	relayGen := func() *turn.RelayAddressGeneratorPortRange {
		return &turn.RelayAddressGeneratorPortRange{
			RelayAddress: relayIP,
			MinPort:      uint16(cfg.RelayMinPort),
			MaxPort:      uint16(cfg.RelayMaxPort),
			Address:      cfg.ListenHost,
			MaxRetries:   64,
		}
	}

	listenAddr := net.JoinHostPort(cfg.ListenHost, strconv.Itoa(cfg.ListenPort))

	udpConn, err := net.ListenPacket("udp4", listenAddr)
	if err != nil {
		log.Fatalf("监听 UDP %s 失败: %v", listenAddr, err)
	}

	pktCfg := turn.PacketConnConfig{
		PacketConn:            udpConn,
		RelayAddressGenerator: relayGen(),
	}

	listenerConfigs := make([]turn.ListenerConfig, 0, 1)
	var tcpListener net.Listener
	if cfg.AllowTCP {
		tcpListener, err = net.Listen("tcp4", listenAddr)
		if err != nil {
			_ = udpConn.Close()
			log.Fatalf("监听 TCP %s 失败: %v", listenAddr, err)
		}
		listenerConfigs = append(listenerConfigs, turn.ListenerConfig{
			Listener:              tcpListener,
			RelayAddressGenerator: relayGen(),
		})
	}

	startedAt := time.Now()

	server, err := turn.NewServer(turn.ServerConfig{
		Realm:             cfg.Realm,
		AuthHandler:       authHandler,
		LoggerFactory:     factory,
		PacketConnConfigs: []turn.PacketConnConfig{pktCfg},
		ListenerConfigs:   listenerConfigs,
	})
	if err != nil {
		_ = udpConn.Close()
		if tcpListener != nil {
			_ = tcpListener.Close()
		}
		log.Fatalf("启动 TURN 服务失败: %v", err)
	}

	log.Printf("TURN 服务已启动 version=%s listen=%s realm=%s public_ip=%s relay=%d-%d tcp=%v status=%s",
		version, listenAddr, cfg.Realm, relayIP.String(), cfg.RelayMinPort, cfg.RelayMaxPort, cfg.AllowTCP, cfg.StatusListen)

	// 本机状态接口
	mux := http.NewServeMux()
	mux.HandleFunc("/healthz", func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "text/plain; charset=utf-8")
		_, _ = w.Write([]byte("ok"))
	})
	mux.HandleFunc("/status", func(w http.ResponseWriter, r *http.Request) {
		payload := map[string]any{
			"ok":                 true,
			"version":            version,
			"uptime_seconds":     int64(time.Since(startedAt).Seconds()),
			"listen":             listenAddr,
			"realm":              cfg.Realm,
			"public_ip":          relayIP.String(),
			"allow_tcp":          cfg.AllowTCP,
			"relay_min_port":     cfg.RelayMinPort,
			"relay_max_port":     cfg.RelayMaxPort,
			"active_allocations": server.AllocationCount(),
			"auth_success_total": atomic.LoadUint64(&authSuccess),
			"auth_failed_total":  atomic.LoadUint64(&authFailed),
		}
		w.Header().Set("Content-Type", "application/json; charset=utf-8")
		_ = json.NewEncoder(w).Encode(payload)
	})

	statusServer := &http.Server{
		Addr:              cfg.StatusListen,
		Handler:           mux,
		ReadHeaderTimeout: 5 * time.Second,
	}
	go func() {
		if err := statusServer.ListenAndServe(); err != nil && !errors.Is(err, http.ErrServerClosed) {
			log.Printf("状态接口启动失败: %v", err)
		}
	}()

	ctx, stop := signal.NotifyContext(context.Background(), os.Interrupt, syscall.SIGTERM)
	defer stop()
	<-ctx.Done()

	log.Printf("收到退出信号，正在关闭 TURN 服务...")
	shutdownCtx, cancel := context.WithTimeout(context.Background(), 3*time.Second)
	defer cancel()
	_ = statusServer.Shutdown(shutdownCtx)
	if err := server.Close(); err != nil {
		log.Printf("关闭 TURN 服务异常: %v", err)
	}
	log.Printf("TURN 服务已退出")
}

// resolveRelayIP 确定中继地址：优先 public_ip；未填写时回退 listen_host（通配地址回退 127.0.0.1）。
func resolveRelayIP(cfg Config, logger logging.LeveledLogger) net.IP {
	if cfg.PublicIP != "" {
		if ip := net.ParseIP(cfg.PublicIP); ip != nil {
			return ip
		}
		logger.Warnf("public_ip 不是合法 IP（%s），已回退为监听地址", cfg.PublicIP)
	}

	host := cfg.ListenHost
	if parsed := net.ParseIP(host); parsed != nil && !parsed.IsUnspecified() {
		return parsed
	}
	logger.Warnf("未配置 public_ip 且监听地址为通配地址，中继地址回退为 127.0.0.1（仅适用于本机调试）")
	return net.ParseIP("127.0.0.1")
}
