package cli

import (
	"fmt"
	"io"
	"strconv"
	"strings"
	"unicode/utf8"

	"github.com/stackpilot/ship/internal/api"
)

func matchServer(servers []api.Server, query string) (api.Server, error) {
	query = strings.TrimSpace(query)
	if query == "" {
		return api.Server{}, fmt.Errorf("pass a server name")
	}
	for _, server := range servers {
		if server.PublicID != "" && server.PublicID == query {
			return server, nil
		}
	}
	if id, err := strconv.Atoi(query); err == nil {
		for _, server := range servers {
			if server.ID == id {
				return server, nil
			}
		}
	}
	var matched []api.Server
	for _, server := range servers {
		if strings.EqualFold(server.Name, query) {
			matched = append(matched, server)
		}
	}
	if len(matched) == 1 {
		return matched[0], nil
	}
	if len(matched) > 1 {
		return api.Server{}, fmt.Errorf("more than one server named %s (%s)", query, serverIDs(matched))
	}
	return api.Server{}, fmt.Errorf("no server named %s", query)
}

func pickProject(projects []api.Project, query string) (api.Project, error) {
	query = strings.TrimSpace(query)
	if query == "" {
		if len(projects) == 1 {
			return projects[0], nil
		}
		if len(projects) == 0 {
			return api.Project{}, fmt.Errorf("no projects yet. Create one with ship projects add, or in the dashboard")
		}
		return api.Project{}, fmt.Errorf("pass a project name: %s", projectNames(projects))
	}
	if id, err := strconv.Atoi(query); err == nil {
		for _, project := range projects {
			if project.ID == id {
				return project, nil
			}
		}
	}
	var matched []api.Project
	for _, project := range projects {
		if strings.EqualFold(project.Name, query) {
			matched = append(matched, project)
		}
	}
	if len(matched) == 1 {
		return matched[0], nil
	}
	if len(matched) > 1 {
		return api.Project{}, fmt.Errorf("more than one project named %s. Pass the id", query)
	}
	return api.Project{}, fmt.Errorf("no project named %s", query)
}

func serverIDs(servers []api.Server) string {
	parts := make([]string, len(servers))
	for i, server := range servers {
		parts[i] = fmt.Sprintf("%s #%d", server.Name, server.ID)
	}
	return strings.Join(parts, ", ")
}

func projectNames(projects []api.Project) string {
	parts := make([]string, len(projects))
	for i, project := range projects {
		parts[i] = project.Name
	}
	return strings.Join(parts, ", ")
}

func printTable(w io.Writer, headers []string, rows [][]string) {
	widths := make([]int, len(headers))
	for i, header := range headers {
		widths[i] = utf8.RuneCountInString(header)
	}
	for _, row := range rows {
		for i, cell := range row {
			if n := utf8.RuneCountInString(cell); n > widths[i] {
				widths[i] = n
			}
		}
	}
	writeRow(w, headers, widths)
	for _, row := range rows {
		writeRow(w, row, widths)
	}
}

func writeRow(w io.Writer, cells []string, widths []int) {
	var b strings.Builder
	for i, cell := range cells {
		if i > 0 {
			b.WriteString("  ")
		}
		b.WriteString(cell)
		if i < len(cells)-1 {
			pad := widths[i] - utf8.RuneCountInString(cell)
			if pad > 0 {
				b.WriteString(strings.Repeat(" ", pad))
			}
		}
	}
	b.WriteByte('\n')
	_, _ = w.Write([]byte(b.String()))
}
