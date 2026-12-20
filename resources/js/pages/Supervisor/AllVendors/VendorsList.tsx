import { useEffect, useState } from "react";
import api from "@/lib/api";
import DataTable from "@/skote/DataTable";
import { addressColumns, contactColumn, nameColumn, routeBadge, uniqueIdColumn } from "@/skote/personColumns";
import { ErrorAlert, LoadingCard, formatNumber } from "@/skote/widgets";

// Interface for Vendors
interface Vendor {
  _id: string;
  name: string;
  vendorId: string;
  email: string;
  phoneNo: string;
  address: {
    addressLine: string;
    city: string;
    state: string;
    pincode: string;
  };
  route: string;
  totalMilkQuantity?: number;
  avgSNF?: number;
  avgFAT?: number;
}

export default function SupervisorVendorsList() {
  const [vendors, setVendors] = useState<Vendor[]>([]);
  const [loading, setLoading] = useState<boolean>(true);
  const [error, setError] = useState<string | null>(null);
  // Add filter state

  useEffect(() => {
    const fetchVendors = async () => {
      try {
        const res = await api.get(
          `/api/supervisor/get-all-vendors`,
          {
            
          }
        );
        setVendors(res.data.vendors || []);
      } catch (err: any) {
        console.error("Error fetching vendors:", err);
        setError(
          err.response?.data?.message ||
            "Failed to fetch vendors. Please try again."
        );
      } finally {
        setLoading(false);
      }
    };

    fetchVendors();
  }, []);


  if (loading) {
    return (
      <LoadingCard />
    );
  }

  if (error) {
    return (
      <ErrorAlert message={error} />
    );
  }

  return (
    <div className="card">
      <div className="card-body">
        <DataTable<Vendor>
          id="supervisor-vendors"
          rows={vendors}
          rowKey={(v) => v._id}
          searchPlaceholder="Name, email, phone, vendor ID, route…"
          emptyMessage="No vendors on your routes yet."
          columns={[
            nameColumn<Vendor>(),
            uniqueIdColumn<Vendor>(),
            { key: "vendorId", header: "Vendor Id" },
            { key: "route", header: "Route", priority: 2, render: (v) => routeBadge(v.route) },
            contactColumn<Vendor>(),
            {
              key: "totalMilkQuantity",
              header: "Total Milk (L)",
              priority: 3,
              align: "end",
              render: (v) => formatNumber(v.totalMilkQuantity ?? 0, 2),
            },
            { key: "avgFAT", header: "Avg FAT %", priority: 4, align: "end", render: (v) => formatNumber(v.avgFAT ?? 0, 2) },
            { key: "avgSNF", header: "Avg SNF %", priority: 4, align: "end", render: (v) => formatNumber(v.avgSNF ?? 0, 2) },
            ...addressColumns<Vendor>(),
          ]}
        />
      </div>
    </div>
  );
}
